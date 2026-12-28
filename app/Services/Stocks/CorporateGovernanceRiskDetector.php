<?php

namespace App\Services\Stocks;

use App\Models\CompanyFinancial;
use App\Models\CorporateGovernanceRiskEvent;
use App\Models\EarningsEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Detects structured governance risk from locally persisted observations. */
class CorporateGovernanceRiskDetector
{
    public function scanSymbol(string $symbol): array
    {
        $symbol = strtoupper(trim($symbol));
        if ($symbol === '' || ! Schema::hasTable('company_financials') || ! Schema::hasTable('corporate_governance_risk_events')) {
            return [];
        }

        $financials = CompanyFinancial::query()->where('symbol', $symbol)->orderBy('fiscal_date')->get();
        $income = $financials->where('statement_type', CompanyFinancial::TYPE_INCOME)->values();
        $balances = $financials->where('statement_type', CompanyFinancial::TYPE_BALANCE_SHEET)->values();
        $cashFlows = $financials->where('statement_type', CompanyFinancial::TYPE_CASH_FLOW)->values();
        $earnings = Schema::hasTable('earnings_events')
            ? EarningsEvent::query()->where('symbol', $symbol)->orderBy('report_date')->get()
            : collect();

        $detections = [];
        $checked = [];
        $latestBalance = $balances->last();
        if ($latestBalance) {
            $equity = $this->number($latestBalance->stockholders_equity);
            if ($equity !== null) {
                $checked[] = 'negative_equity';
                if ($equity < 0) {
                    $detections[] = $this->event($symbol, 'negative_equity', 'warning', $latestBalance->fiscal_date, 'company_financials.balance_sheet.stockholders_equity', [
                        'stockholders_equity' => $equity,
                        'fiscal_date' => $latestBalance->fiscal_date?->toDateString(),
                    ]);
                }
            }
        }

        $dilution = $this->annualDilution($income);
        if ($dilution !== null) {
            $checked[] = 'annual_share_dilution';
            if ($dilution['change_pct'] > 25) {
                $detections[] = $this->event(
                    $symbol,
                    'annual_share_dilution',
                    $dilution['change_pct'] > 50 ? 'high_risk' : 'warning',
                    $dilution['date'],
                    'company_financials.income.weighted_average_shares',
                    $dilution,
                );
            }
        }

        $runway = $this->cashRunway($latestBalance, $cashFlows);
        if ($runway !== null) {
            $checked[] = 'cash_runway';
            if ($runway['months'] < 12) {
                $detections[] = $this->event(
                    $symbol,
                    'cash_runway',
                    $runway['months'] < 6 ? 'high_risk' : 'warning',
                    $runway['date'],
                    'company_financials.balance_sheet_and_cash_flow',
                    $runway,
                );
            }
        }

        $misses = $this->repeatedEarningsMisses($earnings);
        if ($misses !== null) {
            $checked[] = 'repeated_earnings_misses';
            if ($misses['misses'] >= 3) {
                $detections[] = $this->event($symbol, 'repeated_earnings_misses', 'execution_warning', $misses['as_of'], 'earnings_events.analyst_consensus', $misses);
            }
        }

        foreach ($detections as $detection) {
            $this->persistDetection($detection);
        }

        if ($checked !== []) {
            $activeTypes = array_column($detections, 'event_type');
            CorporateGovernanceRiskEvent::query()
                ->where('symbol', $symbol)
                ->where('is_resolved', false)
                ->whereIn('event_type', $checked)
                ->whereNotIn('event_type', $activeTypes ?: ['__none__'])
                ->update(['is_resolved' => true, 'resolved_at' => now(), 'updated_at' => now()]);
        }

        return $detections;
    }

    /** @return array<int, CorporateGovernanceRiskEvent> */
    public function activeEvents(string $symbol): array
    {
        return CorporateGovernanceRiskEvent::query()
            ->where('symbol', strtoupper(trim($symbol)))
            ->where('is_resolved', false)
            ->orderByDesc('detected_date')
            ->get()
            ->all();
    }

    private function annualDilution($income): ?array
    {
        $series = $income->map(function ($row) {
            return [
                'date' => $row->fiscal_date?->toDateString(),
                'shares' => $this->rawNumber($row->raw_metrics, ['weightedAverageShsOut', 'weightedAverageShsOutDil', 'weighted_average_shares_outstanding']),
            ];
        })->filter(fn ($row) => $row['date'] !== null && $row['shares'] !== null && $row['shares'] > 0)->values();
        $latest = $series->last();
        if (! $latest) {
            return null;
        }
        $older = $series->first(function ($row) use ($latest) {
            try {
                $days = \Carbon\CarbonImmutable::parse($row['date'])->diffInDays(\Carbon\CarbonImmutable::parse($latest['date']));

                return $days >= 300 && $days <= 430;
            } catch (\Throwable) {
                return false;
            }
        });
        if (! $older) {
            return null;
        }

        $change = (((float) $latest['shares'] / (float) $older['shares']) - 1) * 100;
        if ($change > 300) {
            return null;
        }

        return [
            'change_pct' => round($change, 2),
            'shares_older' => $older['shares'],
            'shares_latest' => $latest['shares'],
            'period_start' => $older['date'],
            'date' => $latest['date'],
        ];
    }

    private function cashRunway($balance, $cashFlows): ?array
    {
        if (! $balance) {
            return null;
        }
        $cash = $this->rawNumber($balance->raw_metrics, ['cashAndCashEquivalents', 'cashAndCashEquivalentsAtCarryingValue', 'cash_and_cash_equivalents']);
        $burns = $cashFlows->take(-4)->map(fn ($row) => $this->rawNumber($row->raw_metrics, ['operatingCashFlow', 'netCashProvidedByOperatingActivities', 'operating_cash_flow']))
            ->filter(fn ($value) => $value !== null && $value < 0)->values();
        if ($cash === null || $cash < 0 || $burns->count() < 2) {
            return null;
        }

        $quarterlyBurn = abs((float) $burns->avg());
        if ($quarterlyBurn <= 0) {
            return null;
        }

        return [
            'months' => round(($cash / $quarterlyBurn) * 3, 2),
            'cash' => $cash,
            'average_quarterly_operating_burn' => round($quarterlyBurn, 2),
            'date' => $balance->fiscal_date?->toDateString(),
        ];
    }

    private function repeatedEarningsMisses($earnings): ?array
    {
        $observations = $earnings->filter(fn ($row) => $row->eps_estimated !== null && $row->eps_actual !== null)
            ->take(-8)->values();
        if ($observations->count() < 4) {
            return null;
        }

        $misses = $observations->filter(fn ($row) => (float) $row->eps_actual < (float) $row->eps_estimated)->count();

        return ['misses' => $misses, 'observations' => $observations->count(), 'as_of' => $observations->last()->report_date?->toDateString()];
    }

    private function event(string $symbol, string $type, string $severity, mixed $date, string $source, array $evidence): array
    {
        return [
            'symbol' => $symbol,
            'event_type' => $type,
            'severity' => $severity,
            'detected_date' => $date ? (string) $date : now()->toDateString(),
            'source' => $source,
            'evidence' => $evidence,
        ];
    }

    private function persistDetection(array $detection): void
    {
        DB::transaction(function () use ($detection): void {
            $active = CorporateGovernanceRiskEvent::query()
                ->where('symbol', $detection['symbol'])
                ->where('event_type', $detection['event_type'])
                ->where('is_resolved', false)
                ->lockForUpdate()
                ->first();
            if ($active) {
                $active->fill([
                    'severity' => $detection['severity'],
                    'detected_date' => $detection['detected_date'],
                    'source' => $detection['source'],
                    'evidence' => $detection['evidence'],
                ])->save();

                return;
            }

            $suffix = CorporateGovernanceRiskEvent::query()
                ->where('symbol', $detection['symbol'])
                ->where('event_type', $detection['event_type'])
                ->count();
            $key = implode(':', [$detection['symbol'], $detection['event_type'], $detection['detected_date'], $suffix + 1]);
            CorporateGovernanceRiskEvent::query()->create($detection + ['event_key' => $key, 'is_resolved' => false]);
        });
    }

    private function rawNumber(?array $raw, array $keys): ?float
    {
        if (! is_array($raw)) {
            return null;
        }
        foreach ($keys as $key) {
            if (is_numeric($raw[$key] ?? null) && is_finite((float) $raw[$key])) {
                return (float) $raw[$key];
            }
        }

        return null;
    }

    private function number(mixed $value): ?float
    {
        return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
    }
}
