<?php

namespace App\Services\Stocks;

use App\Models\CompanyFinancial;
use App\Models\EarningsEvent;
use Illuminate\Support\Collection;

/** Deterministic, local-data-only management quality calculations. */
class ManagementQualityScorer
{
    public const ALGORITHM_VERSION = '1.0.0';

    public const DEFAULT_COMPONENT_WEIGHTS = [
        'capital_allocation' => 20,
        'shareholder_value' => 20,
        'operational_execution' => 15,
        'earnings_reliability' => 15,
        'financial_stewardship' => 10,
        'insider_alignment' => 10,
        'executive_compensation' => 5,
        'leadership_stability' => 5,
    ];

    public static function metricKeysForComponent(string $component): array
    {
        $definitions = (new self)->metricDefinitions();

        return array_keys(array_filter($definitions, fn (array $definition) => $definition['component'] === $component));
    }

    /**
     * @param  iterable<CompanyFinancial|array<string, mixed>>  $financialRows
     * @param  iterable<EarningsEvent|array<string, mixed>>  $earningsRows
     * @param  array<string, int|float>  $componentWeights
     * @return array<string, mixed>
     */
    public function score(iterable $financialRows, iterable $earningsRows, array $componentWeights, float $minimumCoverage): array
    {
        $financials = collect($financialRows)->map(fn ($row) => $this->row($row));
        $earnings = collect($earningsRows)->map(fn ($row) => $this->row($row));
        $income = $financials->where('statement_type', CompanyFinancial::TYPE_INCOME)->sortBy('fiscal_date')->values();
        $balance = $financials->where('statement_type', CompanyFinancial::TYPE_BALANCE_SHEET)->sortBy('fiscal_date')->values();
        $cashFlow = $financials->where('statement_type', CompanyFinancial::TYPE_CASH_FLOW)->sortBy('fiscal_date')->values();

        $weights = $this->normalizedWeights($componentWeights);
        $metrics = $this->metrics($income, $balance, $cashFlow, $earnings);
        $definitions = $this->metricDefinitions();
        $components = [];
        $excluded = [];
        $earnedPoints = 0.0;
        $availablePoints = 0.0;
        $applicablePoints = array_sum($weights);

        foreach ($weights as $component => $componentWeight) {
            $componentMetrics = array_filter($definitions, fn (array $def) => $def['component'] === $component);
            $metricWeightTotal = array_sum(array_column($componentMetrics, 'share'));
            $componentEarned = 0.0;
            $componentAvailable = 0.0;
            $componentApplicable = $componentWeight;

            foreach ($componentMetrics as $metricKey => $definition) {
                $metric = $metrics[$metricKey];
                $allocated = $metricWeightTotal > 0 ? $componentWeight * ($definition['share'] / $metricWeightTotal) : 0.0;
                if ($metric['status'] === 'available') {
                    $points = $allocated * ((float) $metric['score'] / 100);
                    $metric['applicable_points'] = round($allocated, 4);
                    $metric['available_points'] = round($allocated, 4);
                    $metric['earned_points'] = round($points, 4);
                    $componentAvailable += $allocated;
                    $componentEarned += $points;
                } else {
                    $metric['applicable_points'] = round($allocated, 4);
                    $metric['available_points'] = 0.0;
                    $metric['earned_points'] = 0.0;
                    $excluded[] = ['metric' => $metricKey, 'reason' => $metric['reason'], 'status' => $metric['status']];
                }
                $metrics[$metricKey] = $metric;
            }

            $earnedPoints += $componentEarned;
            $availablePoints += $componentAvailable;
            $components[$component] = [
                'label' => $this->componentLabel($component),
                'score' => $componentAvailable > 0 ? round(($componentEarned / $componentAvailable) * 100, 2) : null,
                'earned_points' => round($componentEarned, 4),
                'available_points' => round($componentAvailable, 4),
                'applicable_points' => round($componentApplicable, 4),
                'coverage_pct' => $componentApplicable > 0 ? round(($componentAvailable / $componentApplicable) * 100, 2) : 0.0,
            ];
        }

        $coverage = $applicablePoints > 0 ? round(($availablePoints / $applicablePoints) * 100, 2) : 0.0;
        $score = $availablePoints > 0 && $coverage >= $minimumCoverage
            ? max(0, min(100, (int) round(($earnedPoints / $availablePoints) * 100)))
            : null;

        $asOfDates = $financials->pluck('fiscal_date')->filter()->map(fn ($date) => (string) $date);

        return [
            'score' => $score,
            'coverage_pct' => $coverage,
            'status' => $score === null ? 'insufficient_coverage' : 'available',
            'components' => $components,
            'metrics' => $metrics,
            'excluded_metrics' => $excluded,
            'observations' => [
                'financial_statement_count' => $financials->count(),
                'earnings_event_count' => $earnings->count(),
                'financial_as_of' => $asOfDates->max(),
                'minimum_coverage_pct' => $minimumCoverage,
                'applicable_points' => round($applicablePoints, 4),
                'available_points' => round($availablePoints, 4),
                'earned_points' => round($earnedPoints, 4),
            ],
            'financial_as_of' => $asOfDates->max(),
        ];
    }

    /** @return array<string, array{component:string,share:float}> */
    private function metricDefinitions(): array
    {
        return [
            'roic' => ['component' => 'capital_allocation', 'share' => 0.4],
            'free_cash_flow_trend' => ['component' => 'capital_allocation', 'share' => 0.35],
            'capex_efficiency' => ['component' => 'capital_allocation', 'share' => 0.25],
            'share_dilution' => ['component' => 'shareholder_value', 'share' => 0.4],
            'fcf_per_share' => ['component' => 'shareholder_value', 'share' => 0.3],
            'stock_based_compensation' => ['component' => 'shareholder_value', 'share' => 0.3],
            'revenue_trend' => ['component' => 'operational_execution', 'share' => 0.35],
            'operating_margin_trend' => ['component' => 'operational_execution', 'share' => 0.35],
            'operating_cash_flow' => ['component' => 'operational_execution', 'share' => 0.3],
            'eps_surprise_reliability' => ['component' => 'earnings_reliability', 'share' => 0.5],
            'revenue_surprise_reliability' => ['component' => 'earnings_reliability', 'share' => 0.5],
            'equity_position' => ['component' => 'financial_stewardship', 'share' => 0.3],
            'cash_debt_balance' => ['component' => 'financial_stewardship', 'share' => 0.35],
            'cash_runway' => ['component' => 'financial_stewardship', 'share' => 0.35],
            'insider_activity' => ['component' => 'insider_alignment', 'share' => 1.0],
            'executive_compensation' => ['component' => 'executive_compensation', 'share' => 1.0],
            'leadership_tenure' => ['component' => 'leadership_stability', 'share' => 1.0],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function metrics(Collection $income, Collection $balance, Collection $cashFlow, Collection $earnings): array
    {
        $latestIncome = $income->last();
        $latestBalance = $balance->last();
        $latestCashFlow = $cashFlow->last();

        $roic = $this->rawNumber($latestIncome, ['returnOnInvestedCapital', 'roic']);
        $roicMetric = $roic === null
            ? $this->unavailable('ROIC is not present in the locally stored income statement metrics.')
            : $this->available($this->linearScore($roic, 0.0, 0.20), $roic, 'latest stored statement ROIC; 0% maps to 0 and 20% or greater maps to 100.');

        $fcfValues = $cashFlow->map(fn ($row) => $this->number($row['free_cash_flow'] ?? $this->rawNumber($row, ['freeCashFlow', 'free_cash_flow'])))->filter(fn ($v) => $v !== null)->values();
        $fcfTrend = $fcfValues->count() >= 3
            ? $this->available(100 * (0.7 * ($fcfValues->filter(fn ($v) => $v > 0)->count() / $fcfValues->count()) + 0.3 * $this->trendScore((float) $fcfValues->first(), (float) $fcfValues->last())), $fcfValues->all(), 'Positive FCF period frequency and direction across the latest three or more stored cash-flow periods.')
            : $this->unavailable('At least three stored free-cash-flow periods are required.');

        $capex = $this->rawNumber($latestCashFlow, ['capitalExpenditure', 'capital_expenditure']);
        $latestFcf = $latestCashFlow ? $this->number($latestCashFlow['free_cash_flow'] ?? null) : null;
        $capexEfficiency = ($capex !== null && abs($capex) > 0 && $latestFcf !== null)
            ? $this->available($this->linearScore($latestFcf / abs($capex), -1.0, 2.0), ['capital_expenditure' => $capex, 'free_cash_flow' => $latestFcf], 'Latest FCF divided by absolute capital expenditure; -1x maps to 0 and 2x maps to 100.')
            : $this->unavailable('Capital expenditure and free cash flow are not both available in stored statements.');

        $shareSeries = $income->map(fn ($row) => ['date' => $row['fiscal_date'] ?? null, 'shares' => $this->rawNumber($row, ['weightedAverageShsOut', 'weightedAverageShsOutDil', 'weighted_average_shares_outstanding'])])->filter(fn ($row) => $row['shares'] !== null && $row['shares'] > 0)->values();
        $shareDilution = $shareSeries->count() >= 2
            ? $this->shareDilutionMetric($shareSeries)
            : $this->unavailable('Split-adjustable weighted-average shares are not available for a one-year comparison.');

        $fcfPerShare = $this->fcfPerShareMetric($cashFlow, $income);
        $sbcRevenue = $this->sbcRevenueMetric($cashFlow, $income);
        $revenueTrend = $this->revenueTrendMetric($income);
        $marginTrend = $this->operatingMarginMetric($income);
        $operatingCash = $this->cashFlowTrendMetric($cashFlow);

        $epsReliability = $this->surpriseReliabilityMetric($earnings, 'eps_estimated', 'eps_actual', 'eps');
        $revenueReliability = $this->surpriseReliabilityMetric($earnings, 'revenue_estimated', 'revenue_actual', 'revenue');

        $equity = $latestBalance ? $this->number($latestBalance['stockholders_equity'] ?? null) : null;
        $equityMetric = $equity === null
            ? $this->unavailable('Shareholders’ equity is not present in the latest stored balance sheet.')
            : $this->available($equity < 0 ? 0 : 100, $equity, 'Latest reported shareholders’ equity; negative equity scores 0, non-negative equity scores 100.');

        $cash = $this->rawNumber($latestBalance, ['cashAndCashEquivalents', 'cashAndCashEquivalentsAtCarryingValue', 'cash_and_cash_equivalents']);
        $debt = $this->rawNumber($latestBalance, ['totalDebt', 'shortTermDebt', 'longTermDebt', 'total_debt']);
        $cashDebtMetric = ($cash !== null && $debt !== null && $cash >= 0 && $debt >= 0)
            ? $this->available($this->linearScore(($cash - max(0, $debt)) / max(1.0, abs($cash) + abs($debt)), -1.0, 1.0), ['cash' => $cash, 'debt' => $debt], 'Cash compared with reported debt; equal cash and debt scores 50, cash above debt scores higher and debt above cash scores lower.')
            : $this->unavailable('Cash and debt are not present in the latest stored balance sheet.');

        $cashFlowRaw = $latestCashFlow ? $this->rawNumber($latestCashFlow, ['operatingCashFlow', 'netCashProvidedByOperatingActivities', 'operating_cash_flow']) : null;
        $cashFlowPeriod = strtoupper((string) ($latestCashFlow['period'] ?? ''));
        $periodMonths = str_starts_with($cashFlowPeriod, 'Q') ? 3 : (in_array($cashFlowPeriod, ['FY', 'ANNUAL', 'YEAR'], true) ? 12 : 3);
        $runway = ($cash !== null && $cash >= 0 && $cashFlowRaw !== null && $cashFlowRaw < 0)
            ? ($cash / max(1.0, abs($cashFlowRaw))) * $periodMonths
            : null;
        $runwayMetric = $runway !== null
            ? $this->available($this->linearScore($runway, 0.0, 24.0), ['cash_runway_months' => round($runway, 2)], 'Cash divided by the latest quarterly or annual operating cash burn (using its stored period); 0 months maps to 0 and 24 months maps to 100.')
            : $this->unavailable('A cash balance and negative operating cash flow are required to estimate runway.');

        return [
            'roic' => $roicMetric,
            'free_cash_flow_trend' => $fcfTrend,
            'capex_efficiency' => $capexEfficiency,
            'share_dilution' => $shareDilution,
            'fcf_per_share' => $fcfPerShare,
            'stock_based_compensation' => $sbcRevenue,
            'revenue_trend' => $revenueTrend,
            'operating_margin_trend' => $marginTrend,
            'operating_cash_flow' => $operatingCash,
            'eps_surprise_reliability' => $epsReliability,
            'revenue_surprise_reliability' => $revenueReliability,
            'equity_position' => $equityMetric,
            'cash_debt_balance' => $cashDebtMetric,
            'cash_runway' => $runwayMetric,
            'insider_activity' => $this->unavailable('Insider ownership and transaction history are not locally available; no optional endpoint was assumed.'),
            'executive_compensation' => $this->unavailable('Executive compensation and reliable peer benchmarks are not locally available.'),
            'leadership_tenure' => $this->unavailable('Historical executive roster snapshots are not locally available.'),
        ];
    }

    private function shareDilutionMetric(Collection $series): array
    {
        $last = $series->last();
        $first = $series->first(fn ($row) => $this->roughlyOneYearApart($row['date'] ?? null, $last['date'] ?? null));
        if ($first === null) {
            return $this->unavailable('Stored weighted-average share observations do not span approximately one year.');
        }

        $growth = (((float) $last['shares'] / (float) $first['shares']) - 1) * 100;
        if ($growth < -20) {
            return $this->unavailable('A large share-count decrease may reflect a reverse split; it is not credited as shareholder-value improvement.');
        }

        return $this->available(max(0, min(100, 100 - (max(0, $growth) * 2))), ['annual_share_change_pct' => round($growth, 2)], 'Annual weighted-average share change; dilution above 50% scores 0, no issuance scores 100, and reductions are capped at neutral to avoid reverse-split rewards.');
    }

    private function fcfPerShareMetric(Collection $cashFlow, Collection $income): array
    {
        $sharesByDate = $income->mapWithKeys(fn ($row) => [(string) ($row['fiscal_date'] ?? '') => $this->rawNumber($row, ['weightedAverageShsOut', 'weightedAverageShsOutDil', 'weighted_average_shares_outstanding'])]);
        $series = $cashFlow->map(function ($row) use ($sharesByDate) {
            $shares = $sharesByDate[(string) ($row['fiscal_date'] ?? '')] ?? null;
            $fcf = $this->number($row['free_cash_flow'] ?? null);

            return $shares && $fcf !== null ? $fcf / $shares : null;
        })->filter(fn ($value) => $value !== null)->values();

        return $series->count() >= 3
            ? $this->available($this->trendScore((float) $series->first(), (float) $series->last()), $series->all(), 'FCF per weighted-average share trend across at least three stored periods; downward/flat-to-up values are bounded to 0–100.')
            : $this->unavailable('FCF and matching weighted-average shares are not available for at least three periods.');
    }

    private function sbcRevenueMetric(Collection $cashFlow, Collection $income): array
    {
        $revenueByDate = $income->mapWithKeys(fn ($row) => [(string) ($row['fiscal_date'] ?? '') => $this->number($row['revenue'] ?? null)]);
        foreach ($cashFlow->reverse() as $row) {
            $sbc = $this->rawNumber($row, ['stockBasedCompensation', 'shareBasedCompensation', 'stock_based_compensation']);
            $revenue = $revenueByDate[(string) ($row['fiscal_date'] ?? '')] ?? null;
            if ($sbc !== null && $revenue !== null && $revenue > 0) {
                $ratio = abs($sbc) / $revenue;

                return $this->available(100 * (1 - max(0, min(1, ($ratio - 0.02) / 0.08))), ['sbc_to_revenue_pct' => round($ratio * 100, 2)], 'Absolute stock-based compensation divided by revenue; at or below 2% scores 100 and at or above 10% scores 0.');
            }
        }

        return $this->unavailable('Stock-based compensation and matching positive revenue are not available.');
    }

    private function revenueTrendMetric(Collection $income): array
    {
        $values = $income->map(fn ($row) => $this->number($row['revenue'] ?? null))->filter(fn ($value) => $value !== null && $value > 0)->values();
        if ($values->count() < 5 || $values->first() < 1_000_000) {
            return $this->unavailable('At least five positive revenue periods and a non-negligible comparison base are required.');
        }

        $growth = ((float) $values->last() / (float) $values->first()) - 1;

        return $this->available($this->linearScore($growth, -0.10, 0.20), ['revenue_growth_pct' => round($growth * 100, 2)], 'Latest revenue compared with the oldest of five or more stored periods; -10% maps to 0 and +20% maps to 100.');
    }

    private function operatingMarginMetric(Collection $income): array
    {
        $margins = $income->map(function ($row) {
            $revenue = $this->number($row['revenue'] ?? null);
            $operatingIncome = $this->rawNumber($row, ['operatingIncome', 'operating_income']);

            return $revenue !== null && $revenue > 0 && $operatingIncome !== null ? $operatingIncome / $revenue : null;
        })->filter(fn ($value) => $value !== null)->values();

        return $margins->count() >= 3
            ? $this->available($this->linearScore((float) $margins->last() - (float) $margins->first(), -0.10, 0.10), ['operating_margin_change_pct_points' => round(($margins->last() - $margins->first()) * 100, 2)], 'Operating margin change over stored periods; -10 percentage points maps to 0 and +10 maps to 100.')
            : $this->unavailable('At least three periods with positive revenue and operating income are required.');
    }

    private function cashFlowTrendMetric(Collection $cashFlow): array
    {
        $values = $cashFlow->map(fn ($row) => $this->rawNumber($row, ['operatingCashFlow', 'netCashProvidedByOperatingActivities', 'operating_cash_flow']))->filter(fn ($value) => $value !== null)->values();
        if ($values->count() < 3) {
            return $this->unavailable('At least three operating cash-flow observations are required.');
        }

        return $this->available($this->trendScore((float) $values->first(), (float) $values->last()), ['operating_cash_flow_change' => round($values->last() - $values->first(), 2)], 'Absolute operating cash-flow improvement across at least three periods, scaled against the initial observation.');
    }

    private function surpriseReliabilityMetric(Collection $earnings, string $estimatedKey, string $actualKey, string $label): array
    {
        $observations = $earnings->filter(fn ($row) => $this->number($row[$estimatedKey] ?? null) !== null && $this->number($row[$actualKey] ?? null) !== null)
            ->sortBy('report_date')->take(-12)->values();
        if ($observations->count() < 4) {
            return $this->unavailable('At least four historical analyst-consensus '.$label.' estimates with actual results are required.');
        }

        $beats = $observations->filter(fn ($row) => (float) $row[$actualKey] > (float) $row[$estimatedKey])->count();
        $score = ($beats / $observations->count()) * 100;

        return $this->available($score, ['observations' => $observations->count(), 'beats' => $beats, 'beat_rate_pct' => round($score, 2)], 'Percentage of the latest up to 12 available analyst-consensus estimates exceeded by actual reported results; near-zero EPS estimates are compared as absolute values, not percentages.');
    }

    private function normalizedWeights(array $weights): array
    {
        $normalized = [];
        foreach (self::DEFAULT_COMPONENT_WEIGHTS as $key => $default) {
            $value = $weights[$key] ?? $default;
            $normalized[$key] = is_numeric($value) ? max(0, (float) $value) : 0.0;
        }
        $weights = $normalized;
        $sum = array_sum($weights);
        if ($sum <= 0) {
            $weights = self::DEFAULT_COMPONENT_WEIGHTS;
            $sum = 100;
        }

        return array_map(fn ($weight) => $weight * 100 / $sum, $weights);
    }

    private function row(mixed $row): array
    {
        if ($row instanceof CompanyFinancial || $row instanceof EarningsEvent) {
            return $row->toArray();
        }

        return is_array($row) ? $row : [];
    }

    private function rawNumber(?array $row, array $keys): ?float
    {
        $raw = $row['raw_metrics'] ?? $row['raw'] ?? [];
        if (! is_array($raw)) {
            return null;
        }

        foreach ($keys as $key) {
            $number = $this->number($raw[$key] ?? null);
            if ($number !== null) {
                return $number;
            }
        }

        return null;
    }

    private function number(mixed $value): ?float
    {
        return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
    }

    private function linearScore(float $value, float $zeroAt, float $fullAt): float
    {
        if ($fullAt === $zeroAt) {
            return 0;
        }

        return max(0, min(100, (($value - $zeroAt) / ($fullAt - $zeroAt)) * 100));
    }

    private function trendScore(float $first, float $last): float
    {
        if (abs($first) < 0.0000001) {
            return $last > $first ? 100 : ($last < $first ? 0 : 50);
        }

        return $this->linearScore($last - $first, -abs($first), abs($first));
    }

    private function available(float $score, mixed $value, string $calculation): array
    {
        return ['status' => 'available', 'score' => max(0, min(100, round($score, 2))), 'value' => $value, 'calculation' => $calculation, 'reason' => null];
    }

    private function unavailable(string $reason): array
    {
        return ['status' => 'unavailable', 'score' => null, 'value' => null, 'calculation' => null, 'reason' => $reason];
    }

    private function roughlyOneYearApart(mixed $start, mixed $end): bool
    {
        if (! is_string($start) || ! is_string($end)) {
            return false;
        }
        try {
            $days = \Carbon\CarbonImmutable::parse($start)->diffInDays(\Carbon\CarbonImmutable::parse($end));

            return $days >= 300 && $days <= 430;
        } catch (\Throwable) {
            return false;
        }
    }

    private function componentLabel(string $key): string
    {
        return match ($key) {
            'capital_allocation' => 'Capital allocation',
            'shareholder_value' => 'Shareholder value preservation',
            'operational_execution' => 'Operational execution',
            'earnings_reliability' => 'Earnings reliability',
            'financial_stewardship' => 'Financial stewardship',
            'insider_alignment' => 'Insider alignment',
            'executive_compensation' => 'Executive compensation',
            'leadership_stability' => 'Leadership stability',
            default => $key,
        };
    }
}
