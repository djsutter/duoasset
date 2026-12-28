<?php

use App\Enums\UserRole;
use App\Models\CompanyFinancial;
use App\Models\CorporateGovernanceRiskEvent;
use App\Models\ManagementScoreSnapshot;
use App\Models\ManagementScoreState;
use App\Models\User;
use App\Services\Stocks\CorporateGovernanceRiskDetector;
use App\Services\Stocks\ManagementQualityScorer;
use App\Services\Stocks\ManagementScoreConfiguration;
use App\Services\Stocks\ManagementScoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('management scores refresh on first evaluation, reuse within interval, and refresh after reset without deleting history', function () {
    $this->travelTo(now()->startOfDay());
    $service = app(ManagementScoreService::class);

    $first = $service->getOrRefresh('THRO');
    expect($first['refreshed'])->toBeTrue()
        ->and($first['snapshot']->status)->toBe('insufficient_coverage')
        ->and(ManagementScoreSnapshot::where('symbol', 'THRO')->count())->toBe(1);

    $second = $service->getOrRefresh('THRO');
    expect($second['refreshed'])->toBeFalse()
        ->and(ManagementScoreSnapshot::where('symbol', 'THRO')->count())->toBe(1);

    $administrator = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);
    app(ManagementScoreConfiguration::class)->resetThrottling($administrator);
    $afterReset = $service->getOrRefresh('THRO');

    expect($afterReset['refreshed'])->toBeTrue()
        ->and(ManagementScoreSnapshot::where('symbol', 'THRO')->count())->toBe(2)
        ->and(ManagementScoreState::where('symbol', 'THRO')->value('acknowledged_reset_generation'))->toBe(1);

    $again = $service->getOrRefresh('THRO');
    expect($again['refreshed'])->toBeFalse()
        ->and(ManagementScoreSnapshot::where('symbol', 'THRO')->count())->toBe(2);

    $this->travelBack();
});

test('management refresh interval is rolling and disabling processing preserves the previous snapshot', function () {
    $this->travelTo(now()->startOfDay());
    $service = app(ManagementScoreService::class);
    $first = $service->getOrRefresh('ROLL');

    $this->travel(29)->days();
    expect($service->getOrRefresh('ROLL')['refreshed'])->toBeFalse();

    $this->travel(1)->day();
    $disabledConfig = app(ManagementScoreConfiguration::class)->get();
    $disabledConfig['enabled'] = false;
    app(ManagementScoreConfiguration::class)->save($disabledConfig);
    $dueButDisabled = $service->getOrRefresh('ROLL');

    expect($dueButDisabled['refreshed'])->toBeFalse()
        ->and($dueButDisabled['snapshot']->id)->toBe($first['snapshot']->id)
        ->and(ManagementScoreSnapshot::where('symbol', 'ROLL')->count())->toBe(1);

    $this->travelBack();
});

test('a custom rolling interval becomes due on its exact expiry day', function () {
    $this->travelTo(now()->startOfDay());
    $configuration = app(ManagementScoreConfiguration::class);
    $settings = $configuration->get();
    $settings['refresh_interval_days'] = 7;
    $configuration->save($settings);
    $service = app(ManagementScoreService::class);

    $service->getOrRefresh('CUSTOM');
    $this->travel(6)->days();
    expect($service->getOrRefresh('CUSTOM')['refreshed'])->toBeFalse();

    $this->travel(1)->day();
    expect($service->getOrRefresh('CUSTOM')['refreshed'])->toBeTrue()
        ->and(ManagementScoreSnapshot::where('symbol', 'CUSTOM')->count())->toBe(2);

    $this->travelBack();
});

test('temporary scoring failures preserve the previous snapshot and apply bounded retry delay', function () {
    $this->travelTo(now()->startOfDay());
    $service = app(ManagementScoreService::class);
    $first = $service->getOrRefresh('FAIL');
    $first['snapshot']->update(['score' => 64, 'status' => 'available']);
    $this->travel(30)->days();

    $scorer = Mockery::mock(ManagementQualityScorer::class);
    $scorer->shouldReceive('score')->once()->andThrow(new RuntimeException('temporary local processing error'));
    $this->app->instance(ManagementQualityScorer::class, $scorer);
    $this->app->forgetInstance(ManagementScoreService::class);

    $failed = app(ManagementScoreService::class)->getOrRefresh('FAIL');
    expect($failed['refreshed'])->toBeFalse()
        ->and($failed['stale'])->toBeTrue()
        ->and($failed['snapshot']->score)->toBe(64)
        ->and(ManagementScoreSnapshot::where('symbol', 'FAIL')->count())->toBe(1)
        ->and(ManagementScoreState::where('symbol', 'FAIL')->value('retry_after'))->not->toBeNull();

    $retry = app(ManagementScoreService::class)->getOrRefresh('FAIL');
    expect($retry['refreshed'])->toBeFalse();

    $this->travelBack();
});

test('structured governance risks are deduplicated and resolved only after a checked observation changes', function () {
    $equity = CompanyFinancial::query()->create([
        'symbol' => 'RISK',
        'statement_type' => CompanyFinancial::TYPE_BALANCE_SHEET,
        'fiscal_date' => '2026-06-30',
        'period' => 'Q2',
        'stockholders_equity' => -250_000,
        'raw_metrics' => [],
    ]);
    $detector = app(CorporateGovernanceRiskDetector::class);

    $first = $detector->scanSymbol('RISK');
    $second = $detector->scanSymbol('RISK');
    expect($first)->toHaveCount(1)
        ->and($second)->toHaveCount(1)
        ->and(CorporateGovernanceRiskEvent::where('symbol', 'RISK')->count())->toBe(1)
        ->and(CorporateGovernanceRiskEvent::where('symbol', 'RISK')->first()->severity)->toBe('warning');

    $equity->update(['stockholders_equity' => 250_000]);
    $detector->scanSymbol('RISK');
    expect(CorporateGovernanceRiskEvent::where('symbol', 'RISK')->first()->is_resolved)->toBeTrue();
});

test('governance detector applies high-risk thresholds for dilution and short cash runway', function () {
    foreach ([
        ['date' => '2025-03-31', 'shares' => 100_000],
        ['date' => '2026-03-31', 'shares' => 160_000],
    ] as $row) {
        CompanyFinancial::query()->create([
            'symbol' => 'DILU',
            'statement_type' => CompanyFinancial::TYPE_INCOME,
            'fiscal_date' => $row['date'],
            'period' => 'Q1',
            'raw_metrics' => ['weightedAverageShsOut' => $row['shares']],
        ]);
    }
    CompanyFinancial::query()->create([
        'symbol' => 'DILU',
        'statement_type' => CompanyFinancial::TYPE_BALANCE_SHEET,
        'fiscal_date' => '2026-03-31',
        'period' => 'Q1',
        'raw_metrics' => ['cashAndCashEquivalents' => 100],
    ]);
    foreach (['2025-09-30', '2025-12-31', '2026-03-31'] as $date) {
        CompanyFinancial::query()->create([
            'symbol' => 'DILU',
            'statement_type' => CompanyFinancial::TYPE_CASH_FLOW,
            'fiscal_date' => $date,
            'period' => 'Q1',
            'raw_metrics' => ['operatingCashFlow' => -100],
        ]);
    }

    app(CorporateGovernanceRiskDetector::class)->scanSymbol('DILU');
    $events = CorporateGovernanceRiskEvent::where('symbol', 'DILU')->get()->keyBy('event_type');

    expect($events['annual_share_dilution']->severity)->toBe('high_risk')
        ->and($events['cash_runway']->severity)->toBe('high_risk')
        ->and((float) $events['cash_runway']->evidence['months'])->toBe(3.0);
});
