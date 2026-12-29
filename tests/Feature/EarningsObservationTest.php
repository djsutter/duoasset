<?php

use App\Models\EarningsAlert;
use App\Models\EarningsEvent;
use App\Models\EarningsObservation;
use App\Models\MarketDataPayload;
use App\Services\MarketData\FakeMarketDataProvider;
use App\Services\MarketData\FmpMarketDataProvider;
use App\Services\MarketData\MarketDataProvider;
use App\Services\Stocks\ManagementScoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Cache::flush();
    config(['market_data.earnings_scanner.enabled' => true]);
});

test('earnings scan stores all reported calendar results without changing alert thresholds', function () {
    $provider = new FakeMarketDataProvider;
    $reportDate = now()->toDateString();
    $provider->calendarRows = [
        [
            'symbol' => 'BEAT',
            'report_date' => $reportDate,
            'eps_estimated' => 1.0,
            'eps_actual' => 1.1,
            'revenue_estimated' => 100_000,
            'revenue_actual' => 110_000,
        ],
        ['symbol' => 'MISS', 'report_date' => $reportDate, 'eps_estimated' => 1.0, 'eps_actual' => 0.9],
        ['symbol' => 'INLINE', 'report_date' => $reportDate, 'eps_estimated' => 1.0, 'eps_actual' => 1.0],
        ['symbol' => 'REVENUE', 'report_date' => $reportDate, 'revenue_estimated' => 100_000, 'revenue_actual' => 90_000],
        ['symbol' => 'ESTIMATE', 'report_date' => $reportDate, 'eps_estimated' => 2.0],
    ];
    $provider->surpriseRows = [[
        'symbol' => 'BEAT',
        'report_date' => $reportDate,
        'eps_estimated' => 1.0,
        'eps_actual' => 1.05,
        'revenue_estimated' => 100_000,
        'revenue_actual' => 110_000,
    ]];
    app()->instance(MarketDataProvider::class, $provider);

    $this->artisan('earnings:scan-surprises', ['--no-digest' => true])->assertSuccessful();
    $this->artisan('earnings:scan-surprises', ['--no-digest' => true])->assertSuccessful();

    expect(EarningsObservation::query()->count())->toBe(5)
        ->and((float) EarningsObservation::where('symbol', 'BEAT')->value('eps_actual'))->toBe(1.05)
        ->and((float) EarningsObservation::where('symbol', 'MISS')->value('eps_actual'))->toBe(0.9)
        ->and((float) EarningsObservation::where('symbol', 'INLINE')->value('eps_actual'))->toBe(1.0)
        ->and(EarningsObservation::where('symbol', 'REVENUE')->value('eps_estimated'))->toBeNull()
        ->and((int) EarningsObservation::where('symbol', 'REVENUE')->value('revenue_actual'))->toBe(90_000)
        ->and(EarningsObservation::where('symbol', 'ESTIMATE')->value('eps_actual'))->toBeNull()
        ->and(EarningsEvent::query()->count())->toBe(0)
        ->and(EarningsAlert::query()->count())->toBe(0);
});

test('local backfill merges retained payloads and does not overwrite existing non-null observations', function () {
    $reportDate = now()->subMonths(5)->toDateString();
    EarningsObservation::query()->create([
        'symbol' => 'STALE',
        'report_date' => $reportDate,
        'eps_estimated' => 3.0,
        'eps_actual' => 4.0,
        'source' => 'fmp',
    ]);

    MarketDataPayload::query()->create([
        'symbol' => 'GLOBAL',
        'data_type' => 'earnings_calendar',
        'period' => 'archive-a',
        'payload' => [
            ['symbol' => 'ARCH', 'report_date' => $reportDate, 'eps_estimated' => 1.0, 'eps_actual' => 1.5],
            ['symbol' => 'STALE', 'report_date' => $reportDate, 'eps_estimated' => 1.0, 'eps_actual' => 1.2],
        ],
        'retrieved_at' => now()->subMonth(),
    ]);
    MarketDataPayload::query()->create([
        'symbol' => 'GLOBAL',
        'data_type' => 'earnings_surprises',
        'period' => 'archive-b',
        'payload' => [
            ['symbol' => 'ARCH', 'report_date' => $reportDate, 'eps_estimated' => 1.0, 'eps_actual' => 1.75, 'revenue_actual' => 500_000],
        ],
        'retrieved_at' => now(),
    ]);

    $provider = new FakeMarketDataProvider;
    $provider->calendarRows = [['symbol' => 'NOT_FETCHED', 'report_date' => $reportDate, 'eps_estimated' => 1.0, 'eps_actual' => 2.0]];
    app()->instance(MarketDataProvider::class, $provider);

    $this->artisan('earnings:backfill-observations')->assertSuccessful();

    expect(EarningsObservation::query()->count())->toBe(2)
        ->and((float) EarningsObservation::where('symbol', 'ARCH')->value('eps_actual'))->toBe(1.75)
        ->and((int) EarningsObservation::where('symbol', 'ARCH')->value('revenue_actual'))->toBe(500_000)
        ->and((float) EarningsObservation::where('symbol', 'STALE')->value('eps_actual'))->toBe(4.0)
        ->and(EarningsObservation::where('symbol', 'NOT_FETCHED')->exists())->toBeFalse();
});

test('provider backfill fetches one bounded calendar window only when explicitly requested', function () {
    $from = now()->startOfYear();
    $to = $from->copy()->addDays(30);
    $provider = Mockery::mock(MarketDataProvider::class);
    $provider->shouldReceive('clearErrors')->once();
    $provider->shouldReceive('lastErrors')->once()->andReturn([]);
    $provider->shouldReceive('earningsCalendar')
        ->once()
        ->withArgs(fn ($requestedFrom, $requestedTo, $fresh) => $requestedFrom->toDateString() === $from->toDateString()
            && $requestedTo->toDateString() === $to->toDateString()
            && $fresh === true)
        ->andReturn([
            ['symbol' => 'LIMITED', 'report_date' => $from->addDays(2)->toDateString(), 'eps_estimated' => 1.0, 'eps_actual' => 1.25],
        ]);
    app()->instance(MarketDataProvider::class, $provider);

    $this->artisan('earnings:backfill-observations', [
        '--from' => $from->toDateString(),
        '--to' => $to->toDateString(),
        '--fetch-provider' => true,
    ])->assertSuccessful();

    expect(EarningsObservation::query()->count())->toBe(1)
        ->and(EarningsObservation::where('symbol', 'LIMITED')->exists())->toBeTrue();
});

test('fmp earnings calendar and surprise reads share one endpoint response per date range', function () {
    Http::fake([
        '*earnings-calendar*' => Http::response([
            ['symbol' => 'CACHE', 'date' => '2026-03-01', 'epsEstimated' => 1.0, 'epsActual' => 1.2],
        ]),
    ]);
    $provider = new FmpMarketDataProvider('https://financialmodelingprep.com/stable', 'test-key');
    $from = now()->startOfYear();
    $to = $from->copy()->addDays(30);

    $surprises = $provider->earningsSurprises($from, $to);
    $calendar = $provider->earningsCalendar($from, $to);

    expect($surprises)->toHaveCount(1)
        ->and($calendar)->toHaveCount(1);
    Http::assertSentCount(1);
});

test('management scoring combines new observations with deduplicated legacy events including zero estimates', function () {
    $dates = ['2025-01-31', '2025-04-30', '2025-07-31'];
    foreach ($dates as $index => $date) {
        EarningsObservation::query()->create([
            'symbol' => 'PAIR',
            'report_date' => $date,
            'eps_estimated' => $index === 0 ? 0 : 1.0,
            'eps_actual' => $index === 0 ? 0 : ($index === 1 ? 1.1 : 0.9),
            'source' => 'fmp',
        ]);
    }
    EarningsEvent::query()->create([
        'source' => 'legacy',
        'symbol' => 'PAIR',
        'report_date' => $dates[0],
        'eps_estimated' => 9.0,
        'eps_actual' => 10.0,
    ]);
    EarningsEvent::query()->create([
        'source' => 'legacy',
        'symbol' => 'PAIR',
        'report_date' => '2025-10-31',
        'eps_estimated' => 1.0,
        'eps_actual' => 1.1,
    ]);

    $snapshot = app(ManagementScoreService::class)->getOrRefresh('PAIR')['snapshot'];

    expect($snapshot->metrics['eps_surprise_reliability']['status'])->toBe('available')
        ->and($snapshot->metrics['eps_surprise_reliability']['value']['observations'])->toBe(4)
        ->and($snapshot->observations['earnings_event_count'])->toBe(4)
        ->and($snapshot->metrics['eps_surprise_reliability']['value']['beats'])->toBe(2);
});