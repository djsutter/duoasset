<?php

namespace App\Console\Commands;

use App\Models\MarketDataPayload;
use App\Services\Earnings\EarningsObservationWriter;
use App\Services\MarketData\MarketDataProvider;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class BackfillEarningsObservations extends Command
{
    protected $signature = 'earnings:backfill-observations
        {--from= : YYYY-MM-DD (default three years ago)}
        {--to= : YYYY-MM-DD (default today)}
        {--symbol= : Limit observations to one symbol}
        {--fetch-provider : Fetch calendar rows from the provider in 90-day windows}';

    protected $description = 'Backfill local earnings observations used by management quality scoring.';

    public function handle(EarningsObservationWriter $writer, MarketDataProvider $provider): int
    {
        try {
            $from = CarbonImmutable::parse($this->option('from') ?: now()->subYears(3)->toDateString())->startOfDay();
            $to = CarbonImmutable::parse($this->option('to') ?: now()->toDateString())->endOfDay();
        } catch (Throwable $exception) {
            $this->error('Invalid date range: '.$exception->getMessage());

            return self::FAILURE;
        }

        if ($from->greaterThan($to)) {
            $this->error('The --from date must be on or before --to.');

            return self::FAILURE;
        }

        $symbolFilter = strtoupper(trim((string) $this->option('symbol')));
        $observations = [];
        $payloadsRead = 0;

        MarketDataPayload::query()
            ->where('symbol', 'GLOBAL')
            ->whereIn('data_type', ['earnings_calendar', 'earnings_surprises'])
            ->select(['id', 'payload', 'retrieved_at'])
            ->chunkById(100, function ($payloads) use ($writer, $from, $to, $symbolFilter, &$observations, &$payloadsRead): void {
                foreach ($payloads as $payload) {
                    $payloadsRead++;
                    $payloadRows = is_array($payload->payload) ? $payload->payload : [];
                    if (isset($payloadRows['symbol'])) {
                        $payloadRows = [$payloadRows];
                    }

                    foreach ($payloadRows as $payloadRow) {
                        if (! is_array($payloadRow)) {
                            continue;
                        }

                        $row = $writer->normalizeRow($payloadRow);
                        if ($row === null || ! $this->isInRange($row['report_date'], $from, $to)) {
                            continue;
                        }
                        if ($symbolFilter !== '' && $row['symbol'] !== $symbolFilter) {
                            continue;
                        }

                        $this->mergeObservation($observations, $row, $payload->retrieved_at ?? now());
                    }
                }
            });

        $fetchProvider = (bool) $this->option('fetch-provider');
        if ($fetchProvider) {
            if (method_exists($provider, 'clearErrors')) {
                $provider->clearErrors();
            }

            $cursor = $from->startOfDay();
            while ($cursor->lessThanOrEqualTo($to)) {
                $windowEnd = $cursor->addDays(89)->endOfDay();
                if ($windowEnd->greaterThan($to)) {
                    $windowEnd = $to;
                }

                try {
                    $providerRows = $provider->earningsCalendar($cursor, $windowEnd, true);
                } catch (Throwable $exception) {
                    $this->warn('Provider calendar request failed for '.$cursor->toDateString().' to '.$windowEnd->toDateString().': '.$exception->getMessage());
                    $providerRows = [];
                }

                foreach ($providerRows as $providerRow) {
                    if (! is_array($providerRow)) {
                        continue;
                    }

                    $row = $writer->normalizeRow($providerRow);
                    if ($row === null || ! $this->isInRange($row['report_date'], $from, $to)) {
                        continue;
                    }
                    if ($symbolFilter !== '' && $row['symbol'] !== $symbolFilter) {
                        continue;
                    }

                    $this->mergeObservation($observations, $row, now());
                }

                $cursor = $windowEnd->addDay()->startOfDay();
            }

            if (method_exists($provider, 'lastErrors')) {
                foreach ($provider->lastErrors() as $error) {
                    $this->warn(sprintf(
                        'Provider %s returned HTTP %d: %s',
                        $error['path'] ?? '?',
                        (int) ($error['status'] ?? 0),
                        trim((string) ($error['body'] ?? '')),
                    ));
                }
            }
        }

        $rows = array_map(function (array $row): array {
            unset($row['_source_retrieved_at']);

            return $row;
        }, array_values($observations));
        $written = 0;
        foreach (array_chunk($rows, 500) as $batch) {
            $written += $writer->upsertRows($batch, preserveExisting: true);
        }

        $this->info(sprintf(
            'Read %d retained payload(s); stored %d distinct observation(s)%s.',
            $payloadsRead,
            $written,
            $fetchProvider ? ' including provider calendar results' : ' from local payloads',
        ));

        return self::SUCCESS;
    }

    private function isInRange(string $date, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        return $date >= $from->toDateString() && $date <= $to->toDateString();
    }

    private function mergeObservation(array &$observations, array $row, mixed $retrievedAt): void
    {
        try {
            $retrievedAt = CarbonImmutable::parse($retrievedAt);
        } catch (Throwable) {
            $retrievedAt = now()->toImmutable();
        }

        $key = $row['symbol'].'|'.$row['report_date'];
        $current = $observations[$key] ?? null;
        $isNewer = $current === null
            || $retrievedAt->greaterThanOrEqualTo(CarbonImmutable::parse($current['_source_retrieved_at']));

        if ($current === null) {
            $observations[$key] = [
                'symbol' => $row['symbol'],
                'report_date' => $row['report_date'],
            ];
        }

        foreach (['fiscal_period', 'eps_estimated', 'eps_actual', 'revenue_estimated', 'revenue_actual', 'source', 'raw'] as $field) {
            if ($row[$field] !== null && ($isNewer || ($current[$field] ?? null) === null)) {
                $observations[$key][$field] = $row[$field];
            }
        }

        $sourceRetrievedAt = $isNewer
            ? $retrievedAt
            : CarbonImmutable::parse($current['_source_retrieved_at']);
        $observations[$key]['retrieved_at'] = $sourceRetrievedAt;
        $observations[$key]['_source_retrieved_at'] = $sourceRetrievedAt;
    }
}