<?php

use App\Livewire\Stocks\Show as StockShow;
use App\Models\Currency;
use App\Models\ManagementScoreSnapshot;
use App\Models\User;
use App\Services\MarketData\FakeMarketDataProvider;
use App\Services\MarketData\MarketDataProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function managementScoreDisplaySnapshotAttributes(array $overrides = []): array
{
    $componentPoints = [
        'capital_allocation' => ['Capital allocation', 8, 20],
        'shareholder_value' => ['Shareholder value preservation', 8, 20],
        'operational_execution' => ['Operational execution', 6, 15],
        'earnings_reliability' => ['Earnings reliability', 0, 15],
        'financial_stewardship' => ['Financial stewardship', 4, 10],
        'insider_alignment' => ['Insider alignment', 0, 10],
        'executive_compensation' => ['Executive compensation', 0, 5],
        'leadership_stability' => ['Leadership stability', 0, 5],
    ];
    $components = [];
    foreach ($componentPoints as $key => [$label, $earned, $applicable]) {
        $available = in_array($key, ['capital_allocation', 'shareholder_value', 'operational_execution', 'financial_stewardship'], true);
        $components[$key] = [
            'label' => $label,
            'score' => $available ? 40 : null,
            'earned_points' => $earned,
            'available_points' => $available ? $applicable : 0,
            'applicable_points' => $applicable,
            'coverage_pct' => $available ? 100 : 0,
        ];
    }

    return array_replace([
        'symbol' => 'PART',
        'calculated_at' => now(),
        'financial_as_of' => '2026-09-30',
        'score' => null,
        'coverage_pct' => 65,
        'status' => 'insufficient_coverage',
        'components' => $components,
        'metrics' => [
            'eps_surprise_reliability' => [
                'status' => 'unavailable',
                'reason' => 'At least four historical analyst-consensus eps estimates with actual results are required.',
            ],
            'revenue_surprise_reliability' => [
                'status' => 'unavailable',
                'reason' => 'At least four historical analyst-consensus revenue estimates with actual results are required.',
            ],
            'insider_activity' => [
                'status' => 'unavailable',
                'reason' => 'Insider ownership and transaction history are not locally available; no optional endpoint was assumed.',
            ],
            'executive_compensation' => [
                'status' => 'unavailable',
                'reason' => 'Executive compensation and reliable peer benchmarks are not locally available.',
            ],
            'leadership_tenure' => [
                'status' => 'unavailable',
                'reason' => 'Historical executive roster snapshots are not locally available.',
            ],
        ],
        'excluded_metrics' => [],
        'observations' => [
            'earned_points' => 26,
            'available_points' => 65,
        ],
        'algorithm_version' => '1.0.0',
        'configuration_fingerprint' => str_repeat('a', 64),
    ], $overrides);
}

function prepareManagementScoreDisplayPage(): User
{
    Currency::factory()->create([
        'currency_code' => 'CAD',
        'name' => 'Canadian Dollar',
        'symbol' => '$',
        'scale' => 2,
        'display_scale' => 2,
        'type' => 'fiat',
        'is_active' => true,
    ]);

    $provider = new FakeMarketDataProvider;
    $provider->quotes['PART'] = ['symbol' => 'PART', 'price' => 10.00];
    app()->instance(MarketDataProvider::class, $provider);

    return User::factory()->create(['email_verified_at' => now()]);
}

test('stock page displays weighted partial scores and reasons from stored snapshots without changing automated status', function () {
    $user = prepareManagementScoreDisplayPage();
    $olderSnapshot = ManagementScoreSnapshot::query()->create(managementScoreDisplaySnapshotAttributes([
        'calculated_at' => now()->subDay(),
    ]));
    $snapshot = ManagementScoreSnapshot::query()->create(managementScoreDisplaySnapshotAttributes());

    Livewire::actingAs($user)
        ->test(StockShow::class, ['symbol' => 'PART'])
        ->assertSeeHtml('data-testid="management-score-value"')
        ->assertSee('40 / 100')
        ->assertSee('Partial coverage')
        ->assertSee('4 of 8 components available')
        ->assertSee('Earnings reliability')
        ->assertSee('Insider alignment')
        ->assertSee('Executive compensation')
        ->assertSee('Leadership stability')
        ->assertSee('At least four historical analyst-consensus eps estimates with actual results are required.')
        ->assertSee('At least four historical analyst-consensus revenue estimates with actual results are required.')
        ->assertSee('Insider ownership and transaction history are not locally available; no optional endpoint was assumed.')
        ->assertSee('Executive compensation and reliable peer benchmarks are not locally available.')
        ->assertSee('Historical executive roster snapshots are not locally available.')
        ->assertSee('Score history')
        ->assertSee('Partial');

    expect($snapshot->fresh()->score)->toBeNull()
        ->and($snapshot->fresh()->status)->toBe('insufficient_coverage')
        ->and($olderSnapshot->fresh()->score)->toBeNull();
});

test('display score distinguishes a real zero from a snapshot with no available points', function () {
    $zeroScore = new ManagementScoreSnapshot([
        'score' => null,
        'observations' => ['earned_points' => 0, 'available_points' => 65],
        'status' => 'insufficient_coverage',
    ]);
    $noData = new ManagementScoreSnapshot([
        'score' => null,
        'observations' => ['earned_points' => 0, 'available_points' => 0],
        'status' => 'insufficient_coverage',
    ]);

    expect($zeroScore->display_score)->toBe(0)
        ->and($noData->display_score)->toBeNull();
});