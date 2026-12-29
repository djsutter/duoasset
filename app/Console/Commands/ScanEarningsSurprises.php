<?php

namespace App\Console\Commands;

use App\Jobs\EnrichEarningsEvent;
use App\Jobs\PrepareScannerRunDigests;
use App\Models\EarningsAlert;
use App\Models\EarningsEvent;
use App\Models\EarningsScanRun;
use App\Models\NotificationDigestDelivery;
use App\Services\Dashboard\DashboardCacheService;
use App\Services\Earnings\EarningsObservationWriter;
use App\Services\Earnings\EarningsSurpriseScorer;
use App\Services\MarketData\MarketDataProvider;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ScanEarningsSurprises extends Command
{
    protected $signature = 'earnings:scan-surprises
        {--from= : YYYY-MM-DD (default today - 1)}
        {--to= : YYYY-MM-DD (default today + 1)}
        {--fresh : bypass earnings cache and fetch fresh surprises and calendar}
        {--force : reprocess existing records or force fresh fetch}
        {--no-digest : do not dispatch digest emails on this run}
        {--scan-run-id= : attach evaluated events and alerts to an existing coordinated EarningsScanRun ID}';

    protected $description = 'Scan FMP earnings calendar/surprises and upsert qualifying events.';

    public function handle(MarketDataProvider $provider, EarningsSurpriseScorer $scorer): int
    {
        if (! config('market_data.earnings_scanner.enabled', true)) {
            $this->warn('Earnings scanner is disabled (EARNINGS_SCANNER_ENABLED=false).');

            return self::SUCCESS;
        }

        EarningsScanRun::ensureRunTrackingSchema();

        $from = CarbonImmutable::parse($this->option('from') ?: CarbonImmutable::today()->subDay())->startOfDay();
        $to = CarbonImmutable::parse($this->option('to') ?: CarbonImmutable::today()->addDay())->endOfDay();
        $force = (bool) $this->option('force') || (bool) $this->option('fresh');

        $this->info("Scanning earnings from {$from->toDateString()} to {$to->toDateString()}");

        if (method_exists($provider, 'clearErrors')) {
            $provider->clearErrors();
        }

        // 1) Earnings surprises (preferred — has actuals + computed surprise).
        $surprises = [];
        try {
            $surprises = $provider->earningsSurprises($from, $to, $force);
        } catch (Throwable $e) {
            Log::error('earnings.surprises_failed', ['msg' => $e->getMessage()]);
        }
        $this->info('Surprise rows: '.count($surprises));

        // 2) Earnings calendar (covers events that don't have a surprise row yet).
        $calendar = [];
        try {
            $calendar = $provider->earningsCalendar($from, $to, $force);
        } catch (Throwable $e) {
            Log::error('earnings.calendar_failed', ['msg' => $e->getMessage()]);
        }
        $this->info('Calendar rows: '.count($calendar));

        // Surface API errors so the user sees subscription / auth / rate-limit issues
        // instead of silently treating them as "no rows".
        if (method_exists($provider, 'lastErrors')) {
            foreach ($provider->lastErrors() as $err) {
                $hint = match ((int) ($err['status'] ?? 0)) {
                    401, 403 => ' (check FMP_API_KEY)',
                    402 => ' (your FMP plan does not allow this date range — try a smaller, more recent window)',
                    429 => ' (rate limit hit)',
                    default => '',
                };
                $this->warn(sprintf(
                    'FMP %s returned HTTP %d%s: %s',
                    $err['path'] ?? '?',
                    (int) ($err['status'] ?? 0),
                    $hint,
                    trim((string) ($err['body'] ?? '')),
                ));
            }
        }

        $merged = $this->mergeRows($surprises, $calendar);
        $storedObservations = Schema::hasTable('earnings_observations')
            ? app(EarningsObservationWriter::class)->upsertRows($merged)
            : 0;

        $hasScanRunsTable = Schema::hasTable('earnings_scan_runs');
        $hasEventScanRunCol = Schema::hasTable('earnings_events') && Schema::hasColumn('earnings_events', 'scan_run_id');
        $hasAlertScanRunCol = Schema::hasTable('earnings_alerts') && Schema::hasColumn('earnings_alerts', 'scan_run_id');

        $suppressDigest = (bool) $this->option('no-digest');
        $coordinator = app(\App\Services\Notifications\ScannerDigestCoordinator::class);
        $explicitRunId = $this->option('scan-run-id');
        $coordinatedRun = $hasScanRunsTable
            ? (is_numeric($explicitRunId)
                ? EarningsScanRun::find((int) $explicitRunId)
                : ($suppressDigest ? null : $coordinator->activeCollectionRun(NotificationDigestDelivery::CATEGORY_EPS_SURPRISE)))
            : null;
        $isCoordinatedSlice = $coordinatedRun !== null;
        $preserveExistingRunId = $suppressDigest && ! $isCoordinatedSlice;

        $scanRun = $coordinatedRun ?? ($hasScanRunsTable
            ? EarningsScanRun::create([
                'started_at' => now(),
                'status' => EarningsScanRun::STATUS_RUNNING,
                'trigger' => 'cli',
                'from_date' => $from->toDateString(),
                'to_date' => $to->toDateString(),
                'summary_data' => [
                    'no_digest' => $suppressDigest,
                ],
            ])
            : null);

        $processed = 0;
        $dispatched = 0;
        $errors = 0;

        foreach ($merged as $row) {
            try {
                // Require actuals on either side to be meaningful.
                $epsActual = $row['eps_actual'] ?? null;
                $epsEstimated = $row['eps_estimated'] ?? null;

                if ($epsActual === null || $epsEstimated === null) {
                    continue;
                }

                // Always calculate from the EPS pair. The provider's reported
                // percentage can be wrong (e.g. split-adjustment mismatch) and
                // must never bypass the EPS sanity guard.
                $surprisePct = EarningsSurpriseScorer::calculateSurprisePercent(
                    (float) $epsActual,
                    (float) $epsEstimated,
                );
                if ($surprisePct === null) {
                    Log::warning('earnings.invalid_eps', [
                        'symbol' => $row['symbol'] ?? null,
                        'report_date' => $row['report_date'] ?? null,
                        'eps_estimated' => $epsEstimated,
                        'eps_actual' => $epsActual,
                    ]);

                    continue;
                }

                // Pre-filter by magnitude to avoid persisting noise — but keep
                // some headroom in BOTH directions (big beats and big misses).
                // Storage floor = min(50, positive_threshold) on |surprise%|.
                $positiveThreshold = (float) config(
                    'market_data.earnings_scanner.positive_threshold',
                    config('market_data.earnings_scanner.min_eps_surprise_percent', 90),
                );
                $storageFloor = min(50.0, $positiveThreshold);
                if (abs((float) $surprisePct) < $storageFloor) {
                    continue;
                }

                $surpriseAbs = (float) $epsActual - (float) $epsEstimated;

                $eventAttributes = array_filter([
                    'company_name' => $row['company_name'] ?? null,
                    'exchange' => $row['exchange'] ?? null,
                    'report_time' => $row['report_time'] ?? null,
                    'fiscal_period' => $row['fiscal_period'] ?? null,
                    'eps_estimated' => $epsEstimated,
                    'eps_actual' => $epsActual,
                    'eps_surprise' => $surpriseAbs,
                    'eps_surprise_percent' => round((float) $surprisePct, 4),
                    'revenue_estimated' => $row['revenue_estimated'] ?? null,
                    'revenue_actual' => $row['revenue_actual'] ?? null,
                    'raw' => $row['raw'] ?? null,
                    'detected_at' => now(),
                ], fn ($v) => $v !== null);

                if ($hasEventScanRunCol && $scanRun !== null && ! $preserveExistingRunId) {
                    $eventAttributes['scan_run_id'] = $scanRun->id;
                }

                $event = EarningsEvent::updateOrCreate(
                    [
                        'source' => 'fmp',
                        'symbol' => $row['symbol'],
                        'report_date' => $row['report_date'],
                    ],
                    $eventAttributes,
                );

                if ($hasEventScanRunCol && $scanRun !== null && $preserveExistingRunId && $event->scan_run_id === null) {
                    $event->scan_run_id = $scanRun->id;
                    $event->save();
                }

                $revEst = $row['revenue_estimated'] ?? null;
                $revAct = $row['revenue_actual'] ?? null;
                if ($revEst && $revAct && (int) $revEst !== 0) {
                    $event->revenue_surprise_percent = round(
                        (((int) $revAct - (int) $revEst) / abs((int) $revEst)) * 100,
                        4,
                    );
                    $event->save();
                }

                $processed++;

                // Always run enrichment — alert creation itself is idempotent
                // on (event_id, alert_type, direction). With --force we still
                // re-run enrichment to refresh profile/quote-derived fields.
                if (! $force && $event->alerts()->count() >= 2) {
                    if ($hasAlertScanRunCol && $scanRun !== null && ! $preserveExistingRunId) {
                        $event->alerts()->update(['scan_run_id' => $scanRun->id]);
                    }

                    // Already alerted in both directions — nothing more to do.
                    continue;
                }

                // Run enrichment synchronously so Company / Exchange / Market Cap
                // are populated immediately — otherwise on a default install
                // (QUEUE_CONNECTION=database) the jobs pile up until a worker
                // is started, leaving those columns empty on the watchlist.
                EnrichEarningsEvent::dispatchSync($event->id, $scanRun?->id, $force, $preserveExistingRunId);
                $dispatched++;
            } catch (Throwable $e) {
                $errors++;
                Log::error('earnings.row_failed', [
                    'symbol' => $row['symbol'] ?? null,
                    'msg' => $e->getMessage(),
                ]);
                // Continue with next row — never fail the whole command.
            }
        }

        if ($scanRun !== null && $hasAlertScanRunCol && ! $preserveExistingRunId && ($processed > 0 || $isCoordinatedSlice)) {
            EarningsAlert::query()
                ->where('alert_type', 'eps_surprise')
                ->whereHas('earningsEvent', function ($q) use ($from, $to) {
                    $q->whereBetween('report_date', [$from->toDateString(), $to->toDateString()]);
                })
                ->update(['scan_run_id' => $scanRun->id]);
        }

        if ($scanRun !== null) {
            if ($isCoordinatedSlice) {
                $coordinator->recordEarningsSliceSummary(
                    $scanRun->id,
                    $processed,
                    $errors,
                    $from->toDateString(),
                    $to->toDateString(),
                );
            } else {
                $alertsInRun = $hasAlertScanRunCol
                    ? EarningsAlert::where('scan_run_id', $scanRun->id)->count()
                    : $dispatched;

                $scanRun->update([
                    'status' => EarningsScanRun::STATUS_COMPLETED,
                    'completed_at' => now(),
                    'events_processed' => $processed,
                    'alerts_created' => $alertsInRun,
                    'error_count' => $errors,
                ]);

                if (! $this->option('no-digest')) {
                    PrepareScannerRunDigests::dispatch(
                        NotificationDigestDelivery::CATEGORY_EPS_SURPRISE,
                        $scanRun->id,
                    );
                }
            }
        }

        $this->info("Processed: $processed, enrichment jobs dispatched: $dispatched");
        $this->info("Earnings observations stored: $storedObservations");

        app(DashboardCacheService::class)->invalidateEpsSurprises();

        return self::SUCCESS;
    }

    /**
     * Merge surprise + calendar rows keyed by symbol+date.
     * Surprise data wins on overlap (it has actuals + provider's surprise%).
     */
    protected function mergeRows(array $surprises, array $calendar): array
    {
        $map = [];

        foreach ($calendar as $row) {
            $key = $row['symbol'].'|'.$row['report_date'];
            $map[$key] = $row;
        }

        foreach ($surprises as $row) {
            $key = $row['symbol'].'|'.$row['report_date'];
            $map[$key] = array_merge($map[$key] ?? [], array_filter($row, fn ($v) => $v !== null));
        }

        return array_values($map);
    }
}
