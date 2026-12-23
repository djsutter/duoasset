<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::get('/notifications/opt-out', [\App\Http\Controllers\NotificationOptOutController::class, 'show'])->name('notifications.opt-out');
Route::post('/notifications/opt-out', [\App\Http\Controllers\NotificationOptOutController::class, 'update'])->name('notifications.opt-out.update');

Route::post('/webhooks/payment', \App\Http\Controllers\PaymentWebhookController::class)->name('webhooks.payment');
Route::post('/webhooks/swipe', \App\Http\Controllers\PaymentWebhookController::class)->name('webhooks.swipe');

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/notifications', 'settings.notifications')->name('settings.notifications');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');

    Route::get('settings/notifications/unsubscribe/{category}', [\App\Http\Controllers\NotificationSubscriptionController::class, 'confirm'])
        ->name('notifications.unsubscribe.confirm');
    Route::post('settings/notifications/unsubscribe/{category}', [\App\Http\Controllers\NotificationSubscriptionController::class, 'unsubscribe'])
        ->name('notifications.unsubscribe.perform');
});

Route::view('dashboard', 'dashboard')
    ->middleware(['domain:dashboard'])
    ->name('dashboard');

Route::middleware(['domain:futures'])->group(function () {
    Route::get('/futures/{symbol}/candles', [\App\Http\Controllers\StockCandlesController::class, 'candles'])
        ->where('symbol', '[A-Za-z0-9_.\-]+')
        ->name('futures.candles');
    Route::get('/futures/{symbol}/news', [\App\Http\Controllers\StockCandlesController::class, 'news'])
        ->where('symbol', '[A-Za-z0-9_.\-]+')
        ->name('futures.news');
    Route::get('/futures/{symbol}/news-impact', [\App\Http\Controllers\StockCandlesController::class, 'newsImpact'])
        ->where('symbol', '[A-Za-z0-9_.\-]+')
        ->name('futures.news-impact');
    Route::get('/futures/{symbol}', \App\Livewire\Stocks\Show::class)
        ->middleware(\App\Http\Middleware\EnsureCanonicalInstrumentRoute::class.':futures')
        ->where('symbol', '[A-Za-z0-9_.\-]+')
        ->name('futures.show');
});

Route::middleware([
    'auth',
    'verified',
])->group(function () {
    Route::get('/subscription', \App\Livewire\Subscription\Index::class)->name('subscription');
    Route::get('/subscribe', \App\Livewire\Subscription\Index::class)->name('subscription.index');

    Route::middleware(['can:admin'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/configuration', \App\Livewire\Admin\Configuration::class)->name('config');
        Route::get('/accounts', \App\Livewire\Admin\ManageAccounts::class)->name('accounts');
        Route::get('/logs', \App\Livewire\Admin\ErrorLogs::class)->name('logs');
        Route::get('/setup-run-report', \App\Livewire\Admin\SetupRunReport::class)->name('setup-run-report');
    });

    Route::middleware(['domain:crypto'])->group(function () {
        Route::get('/import', \App\Livewire\Import\Index::class)->name('import.index');
        Route::get('/import/stage', \App\Livewire\Import\Stage::class)->name('import.stage');

        Route::get('/wallets', \App\Livewire\Wallets\Index::class)->name('wallets.index');
        Route::get('/wallets/create', \App\Livewire\Wallets\Edit::class)->name('wallets.create');
        Route::get('/wallets/{wallet}', \App\Livewire\Wallets\Show::class)->name('wallets.show');
        Route::get('/wallets/{wallet}/edit', \App\Livewire\Wallets\Edit::class)->name('wallets.edit');

        Route::get('/currencies', \App\Livewire\Currencies\Index::class)->name('currencies.index');
        Route::get('/platforms', \App\Livewire\Platforms\Index::class)->name('platforms.index');
        Route::get('/platforms/{platform}', \App\Livewire\Platforms\Show::class)->name('platforms.show');

        Route::get('/reports', \App\Livewire\Reports\Index::class)->name('reports.index');
        Route::get('/reports/transactions', \App\Livewire\Reports\Transactions::class)->name('reports.transactions');
        Route::get('/reports/capital-gains', \App\Livewire\Reports\CapitalGains::class)->name('reports.capital-gains');
        Route::get('/reports/acb-audit-ledger', \App\Livewire\Reports\AcbAuditLedger::class)->name('reports.acb-audit-ledger');

        Route::get('invest-events/holdings', \App\Livewire\InvestEvents\Holdings::class)->name('invest-events.holdings');

        Route::get('/transactions/external', \App\Livewire\Transactions\External::class)->name('transactions.external');
        Route::get('/transactions/trades', \App\Livewire\Transactions\Trades::class)->name('transactions.trades');
        Route::get('/transactions/replay', \App\Livewire\Transactions\Replay::class)->name('transactions.replay');

        Route::get('/acb', \App\Livewire\Acb\Index::class)->name('acb.index');
        Route::get('/acb/{asset}', \App\Livewire\Acb\Show::class)->name('acb.show');

        Route::get('/tax/schedule3', \App\Livewire\Tax\Schedule3::class)->name('tax.schedule3');
        Route::get('/tax/schedule3/{year}/{asset}', \App\Livewire\Tax\Schedule3AssetDispositions::class)->name('tax.schedule3.asset');
        Route::get('/tax/schedule3/{year}/{asset}/{acbEvent}', \App\Livewire\Tax\Schedule3DispositionShow::class)->name('tax.schedule3.disposition');
        Route::get('/tax/dispositions-ledger', \App\Livewire\Tax\DispositionsLedger::class)->name('tax.dispositions-ledger');
        Route::get('/tax/pool-ledger', \App\Livewire\Tax\PoolLedger::class)->name('tax.pool-ledger');
        Route::get('/tax/continuity-summary', \App\Livewire\Tax\ContinuitySummary::class)->name('tax.continuity-summary');
    });

    Route::middleware(['domain:stocks'])->group(function () {
        Route::get('/stocks', \App\Livewire\Stocks\Index::class)->name('stocks.index');
        Route::get('/stocks/{symbol}/candles', [\App\Http\Controllers\StockCandlesController::class, 'candles'])
            ->where('symbol', '[A-Za-z0-9_.\-]+')
            ->name('stocks.candles');
        Route::get('/stocks/{symbol}/news', [\App\Http\Controllers\StockCandlesController::class, 'news'])
            ->where('symbol', '[A-Za-z0-9_.\-]+')
            ->name('stocks.news');
        Route::get('/stocks/{symbol}/news-impact', [\App\Http\Controllers\StockCandlesController::class, 'newsImpact'])
            ->where('symbol', '[A-Za-z0-9_.\-]+')
            ->name('stocks.news-impact');
        Route::get('/stocks/{symbol}', \App\Livewire\Stocks\Show::class)
            ->middleware(\App\Http\Middleware\EnsureCanonicalInstrumentRoute::class.':stock')
            ->where('symbol', '[A-Za-z0-9_.\-]+')
            ->name('stocks.show');

        Route::get('/stock/{symbol}/candles', [\App\Http\Controllers\StockCandlesController::class, 'candles'])
            ->where('symbol', '[A-Za-z0-9_.\-]+')
            ->name('stock.candles');
        Route::get('/stock/{symbol}/news', [\App\Http\Controllers\StockCandlesController::class, 'news'])
            ->where('symbol', '[A-Za-z0-9_.\-]+')
            ->name('stock.news');
        Route::get('/stock/{symbol}/news-impact', [\App\Http\Controllers\StockCandlesController::class, 'newsImpact'])
            ->where('symbol', '[A-Za-z0-9_.\-]+')
            ->name('stock.news-impact');
        Route::get('/stock/{symbol}', \App\Livewire\Stocks\Show::class)
            ->middleware(\App\Http\Middleware\EnsureCanonicalInstrumentRoute::class.':stock')
            ->where('symbol', '[A-Za-z0-9_.\-]+')
            ->name('stock.show');

        Route::get('/money-flows', \App\Livewire\MoneyFlows\Index::class)->name('money-flows.index');

        Route::get('/watchlists', \App\Livewire\Watchlists\Index::class)->name('watchlists.index');
        Route::get('/watchlist/earnings-surprises', \App\Livewire\Watchlists\EarningsSurprises::class)
            ->name('watchlists.earnings-surprises');
        Route::get('/watchlist/eps-revisions', \App\Livewire\Watchlists\EpsRevisions::class)
            ->name('watchlists.eps-revisions');
        Route::get('/watchlist/stock-buy-setups', \App\Livewire\Watchlists\StockBuySetups::class)
            ->name('watchlists.stock-buy-setups');
        Route::get('/watchlists/{watchlist}', \App\Livewire\Watchlists\Show::class)->name('watchlists.show');
    });
});

require __DIR__.'/auth.php';
