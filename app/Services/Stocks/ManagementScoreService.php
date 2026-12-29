<?php

namespace App\Services\Stocks;

use App\Models\CompanyFinancial;
use App\Models\EarningsObservation;
use App\Models\EarningsEvent;
use App\Models\ManagementScoreSnapshot;
use App\Models\ManagementScoreState;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ManagementScoreService
{
    public function __construct(
        private readonly ManagementQualityScorer $scorer,
        private readonly ManagementScoreConfiguration $configuration,
    ) {}

    /** @return array{snapshot: ManagementScoreSnapshot|null, stale: bool, refreshed: bool} */
    public function getOrRefresh(string $symbol): array
    {
        $symbol = strtoupper(trim($symbol));
        if ($symbol === '' || ! Schema::hasTable('management_score_snapshots') || ! Schema::hasTable('company_financials')) {
            return ['snapshot' => null, 'stale' => false, 'refreshed' => false];
        }

        $snapshot = $this->latest($symbol);
        $settings = $this->configuration->get();
        if (! $settings['enabled'] || ! $this->isDue($symbol, $settings['refresh_interval_days'])) {
            return ['snapshot' => $snapshot, 'stale' => $this->hasFailure($symbol), 'refreshed' => false];
        }

        try {
            return Cache::lock('duoasset.management-score.'.sha1($symbol), 300)->block(0, function () use ($symbol, $settings): array {
                if (! $this->isDue($symbol, $settings['refresh_interval_days'])) {
                    return ['snapshot' => $this->latest($symbol), 'stale' => $this->hasFailure($symbol), 'refreshed' => false];
                }

                return $this->refresh($symbol, $settings);
            });
        } catch (Throwable $exception) {
            if ($exception instanceof \Illuminate\Contracts\Cache\LockTimeoutException) {
                return ['snapshot' => $this->latest($symbol), 'stale' => false, 'refreshed' => false];
            }

            $this->recordFailure($symbol, $exception);
            Log::warning('management_score.refresh_failed', [
                'symbol' => $symbol,
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
            ]);

            return ['snapshot' => $this->latest($symbol), 'stale' => true, 'refreshed' => false];
        }
    }

    public function latest(string $symbol): ?ManagementScoreSnapshot
    {
        return ManagementScoreSnapshot::query()->where('symbol', strtoupper(trim($symbol)))->orderByDesc('calculated_at')->orderByDesc('id')->first();
    }

    public function nextEligibleAt(string $symbol): ?\Illuminate\Support\Carbon
    {
        $state = ManagementScoreState::query()->where('symbol', strtoupper(trim($symbol)))->first();
        if (! $state?->last_completed_at) {
            return now();
        }
        if ((int) $state->acknowledged_reset_generation < $this->configuration->resetGeneration()) {
            return now();
        }

        return $state->last_completed_at->copy()->addDays($this->configuration->get()['refresh_interval_days']);
    }

    public function isDue(string $symbol, ?int $intervalDays = null): bool
    {
        $symbol = strtoupper(trim($symbol));
        $state = ManagementScoreState::query()->where('symbol', $symbol)->first();
        if ($state?->retry_after && $state->retry_after->isFuture()) {
            return false;
        }

        $generation = $this->configuration->resetGeneration();
        if ($state === null || $state->last_completed_at === null || (int) $state->acknowledged_reset_generation < $generation) {
            return true;
        }

        $intervalDays ??= $this->configuration->get()['refresh_interval_days'];

        return $state->last_completed_at->copy()->addDays($intervalDays)->lessThanOrEqualTo(now());
    }

    private function refresh(string $symbol, array $settings): array
    {
        $generation = $this->configuration->resetGeneration();
        $financialRows = CompanyFinancial::query()->where('symbol', $symbol)->orderBy('fiscal_date')->get();
        $earningsRows = $this->earningsRows($symbol);

        $result = $this->scorer->score($financialRows, $earningsRows, $settings['component_weights'], $settings['minimum_coverage_pct']);
        $fingerprint = hash('sha256', json_encode([
            'version' => ManagementQualityScorer::ALGORITHM_VERSION,
            'settings' => $settings,
        ], JSON_THROW_ON_ERROR));

        $snapshot = DB::transaction(function () use ($symbol, $generation, $result, $fingerprint): ManagementScoreSnapshot {
            $snapshot = ManagementScoreSnapshot::query()->create([
                'symbol' => $symbol,
                'calculated_at' => now(),
                'financial_as_of' => $result['financial_as_of'],
                'score' => $result['score'],
                'coverage_pct' => $result['coverage_pct'],
                'status' => $result['status'],
                'components' => $result['components'],
                'metrics' => $result['metrics'],
                'excluded_metrics' => $result['excluded_metrics'],
                'observations' => $result['observations'],
                'algorithm_version' => ManagementQualityScorer::ALGORITHM_VERSION,
                'configuration_fingerprint' => $fingerprint,
            ]);

            ManagementScoreState::query()->updateOrCreate(
                ['symbol' => $symbol],
                [
                    'last_completed_at' => now(),
                    'last_attempted_at' => now(),
                    'retry_after' => null,
                    'consecutive_failures' => 0,
                    'acknowledged_reset_generation' => $generation,
                    'last_error' => null,
                ],
            );

            return $snapshot;
        });

        return ['snapshot' => $snapshot, 'stale' => false, 'refreshed' => true];
    }

    private function recordFailure(string $symbol, Throwable $exception): void
    {
        $state = ManagementScoreState::query()->firstOrNew(['symbol' => $symbol]);
        $state->consecutive_failures = min(100, (int) $state->consecutive_failures + 1);
        $minutes = match (true) {
            $state->consecutive_failures <= 1 => 15,
            $state->consecutive_failures === 2 => 60,
            default => 360,
        };
        $state->last_attempted_at = now();
        $state->retry_after = now()->addMinutes($minutes);
        $state->last_error = mb_substr($exception->getMessage(), 0, 2000);
        $state->save();
    }

    private function hasFailure(string $symbol): bool
    {
        return ManagementScoreState::query()->where('symbol', strtoupper(trim($symbol)))->whereNotNull('last_error')->exists();
    }

    private function earningsRows(string $symbol): \Illuminate\Support\Collection
    {
        $rows = [];

        if (Schema::hasTable('earnings_observations')) {
            foreach (EarningsObservation::query()->where('symbol', $symbol)->orderBy('report_date')->get() as $observation) {
                $reportDate = $observation->report_date?->toDateString();
                if ($reportDate === null) {
                    continue;
                }

                $rows[$reportDate] = [
                    'report_date' => $reportDate,
                    'eps_estimated' => $observation->eps_estimated,
                    'eps_actual' => $observation->eps_actual,
                    'revenue_estimated' => $observation->revenue_estimated,
                    'revenue_actual' => $observation->revenue_actual,
                ];
            }
        }

        if (Schema::hasTable('earnings_events')) {
            foreach (EarningsEvent::query()->where('symbol', $symbol)->orderBy('report_date')->get() as $event) {
                $reportDate = $event->report_date?->toDateString();
                if ($reportDate === null) {
                    continue;
                }

                $rows[$reportDate] ??= ['report_date' => $reportDate];
                foreach (['eps_estimated', 'eps_actual', 'revenue_estimated', 'revenue_actual'] as $field) {
                    if (($rows[$reportDate][$field] ?? null) === null && $event->{$field} !== null) {
                        $rows[$reportDate][$field] = $event->{$field};
                    }
                }
            }
        }

        return collect(array_values($rows))->sortBy('report_date')->values();
    }
}
