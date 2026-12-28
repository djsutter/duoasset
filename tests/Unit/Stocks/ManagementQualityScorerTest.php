<?php

use App\Models\CompanyFinancial;
use App\Services\Stocks\ManagementQualityScorer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

function managementScoreTestObservations(float $latestShares = 10_500_000): array
{
    $income = [];
    $cashFlows = [];
    for ($index = 0; $index < 8; $index++) {
        $date = CarbonImmutable::parse('2024-06-30')->addMonths($index * 3)->toDateString();
        $revenue = 2_000_000 + ($index * 100_000);
        $shares = $index === 7 ? $latestShares : 10_000_000;
        $income[] = [
            'statement_type' => CompanyFinancial::TYPE_INCOME,
            'fiscal_date' => $date,
            'revenue' => $revenue,
            'raw_metrics' => [
                'returnOnInvestedCapital' => 0.15,
                'weightedAverageShsOut' => $shares,
                'operatingIncome' => $revenue * 0.15,
            ],
        ];
        $cashFlows[] = [
            'statement_type' => CompanyFinancial::TYPE_CASH_FLOW,
            'fiscal_date' => $date,
            'free_cash_flow' => 250_000 + ($index * 10_000),
            'raw_metrics' => [
                'capitalExpenditure' => -100_000,
                'operatingCashFlow' => 300_000 + ($index * 10_000),
                'stockBasedCompensation' => 30_000,
            ],
        ];
    }

    return [
        'financials' => array_merge($income, $cashFlows, [[
            'statement_type' => CompanyFinancial::TYPE_BALANCE_SHEET,
            'fiscal_date' => '2026-03-31',
            'stockholders_equity' => 1_000_000,
            'raw_metrics' => ['cashAndCashEquivalents' => 500_000, 'totalDebt' => 100_000],
        ]]),
        'earnings' => array_map(fn ($index) => [
            'report_date' => CarbonImmutable::parse('2024-06-30')->addMonths($index * 3)->toDateString(),
            'eps_estimated' => 0.0,
            'eps_actual' => $index % 2 === 0 ? 0.01 : -0.01,
            'revenue_estimated' => 2_000_000,
            'revenue_actual' => $index % 2 === 0 ? 2_010_000 : 1_990_000,
        ], range(0, 7)),
    ];
}

test('management score is bounded, explainable, reproducible, and computes coverage from valid metric points', function () {
    $observations = managementScoreTestObservations();
    $scorer = new ManagementQualityScorer;

    $first = $scorer->score($observations['financials'], $observations['earnings'], ManagementQualityScorer::DEFAULT_COMPONENT_WEIGHTS, 70);
    $second = $scorer->score($observations['financials'], $observations['earnings'], ManagementQualityScorer::DEFAULT_COMPONENT_WEIGHTS, 70);

    expect($first['status'])->toBe('available')
        ->and($first['score'])->toBeGreaterThanOrEqual(0)
        ->and($first['score'])->toBeLessThanOrEqual(100)
        ->and($first['coverage_pct'])->toBeGreaterThanOrEqual(70)
        ->and($first['metrics']['eps_surprise_reliability']['value']['observations'])->toBe(8)
        ->and($first['metrics']['insider_activity']['status'])->toBe('unavailable')
        ->and($first['score'])->toBe($second['score'])
        ->and($first['metrics'])->toBe($second['metrics']);
});

test('management score is unavailable when coverage is below the configured minimum or no data applies', function () {
    $observations = managementScoreTestObservations();
    $scorer = new ManagementQualityScorer;

    $highThreshold = $scorer->score($observations['financials'], $observations['earnings'], ManagementQualityScorer::DEFAULT_COMPONENT_WEIGHTS, 90);
    $noData = $scorer->score([], [], ManagementQualityScorer::DEFAULT_COMPONENT_WEIGHTS, 70);

    expect($highThreshold['score'])->toBeNull()
        ->and($highThreshold['status'])->toBe('insufficient_coverage')
        ->and($noData['score'])->toBeNull()
        ->and($noData['coverage_pct'])->toBe(0.0)
        ->and($noData['observations']['available_points'])->toBe(0.0);
});

test('reverse-split-like share reductions do not earn management score credit', function () {
    $observations = managementScoreTestObservations(1_000_000);
    $result = (new ManagementQualityScorer)->score(
        $observations['financials'],
        $observations['earnings'],
        ManagementQualityScorer::DEFAULT_COMPONENT_WEIGHTS,
        0,
    );

    expect($result['metrics']['share_dilution']['status'])->toBe('unavailable')
        ->and($result['metrics']['share_dilution']['reason'])->toContain('reverse split');
});

test('zero revenue, capex, and share denominators are excluded instead of creating extreme points', function () {
    $result = (new ManagementQualityScorer)->score([
        [
            'statement_type' => CompanyFinancial::TYPE_INCOME,
            'fiscal_date' => '2026-03-31',
            'revenue' => 0,
            'raw_metrics' => ['operatingIncome' => 0, 'weightedAverageShsOut' => 0],
        ],
        [
            'statement_type' => CompanyFinancial::TYPE_CASH_FLOW,
            'fiscal_date' => '2026-03-31',
            'free_cash_flow' => 0,
            'raw_metrics' => ['capitalExpenditure' => 0, 'operatingCashFlow' => 0, 'stockBasedCompensation' => 0],
        ],
    ], [], ManagementQualityScorer::DEFAULT_COMPONENT_WEIGHTS, 0);

    expect($result['metrics']['revenue_trend']['status'])->toBe('unavailable')
        ->and($result['metrics']['operating_margin_trend']['status'])->toBe('unavailable')
        ->and($result['metrics']['capex_efficiency']['status'])->toBe('unavailable')
        ->and($result['metrics']['share_dilution']['status'])->toBe('unavailable');
});

test('setup scoring uses the management score only when enabled and excludes unavailable data', function () {
    $config = app(\App\Services\Stocks\BuySetupConfigService::class);
    $saved = $config->getConfig();
    $weights = $saved['setup_types']['heartbeat_consolidation_spike']['score_weights'];
    expect($weights['management_quality']['enabled'])->toBeFalse();

    $saved['setup_types']['heartbeat_consolidation_spike']['score_weights']['management_quality'] = [
        'enabled' => true,
        'weight' => 20,
    ];
    $config->saveConfig($saved);

    $alert = new \App\Models\StockBuySetupAlert([
        'setup_type' => 'heartbeat_consolidation_spike',
        'management_quality_score' => 80,
        'management_quality_coverage_pct' => 75,
    ]);
    $breakdown = (new \App\Services\Stocks\StockBuySetupScorer)->breakdown($alert);

    expect($breakdown['management_quality']['points'])->toBe(16)
        ->and($breakdown['management_quality']['max'])->toBe(20);

    $unavailable = new \App\Models\StockBuySetupAlert(['setup_type' => 'heartbeat_consolidation_spike']);
    $unavailableBreakdown = (new \App\Services\Stocks\StockBuySetupScorer)->breakdown($unavailable);
    expect($unavailableBreakdown['management_quality']['points'])->toBe(0)
        ->and($unavailableBreakdown['management_quality']['max'])->toBe(0);
});
