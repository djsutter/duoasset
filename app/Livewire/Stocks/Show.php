<?php

namespace App\Livewire\Stocks;

use App\Exceptions\MarketDataProviderException;
use App\Enums\Currency;
use App\Enums\Exchange;
use App\Enums\MoatLevel;
use App\Models\Stock;
use App\Models\StockBuySetupAlert;
use App\Models\CorporateGovernanceRiskEvent;
use App\Models\ManagementScoreSnapshot;
use App\Models\ManagementScoreState;
use App\Models\Watchlist;
use App\Models\WatchlistItem;
use App\Services\MarketData\MarketDataProvider;
use App\Services\Stocks\InstrumentClassifier;
use App\Services\Stocks\InstrumentNewsService;
use App\Services\Stocks\ManagementScoreService;
use App\Services\Stocks\StockBuySetupScorer;
use App\Services\Stocks\StockChartService;
use App\Services\Stocks\StockProvisioner;
use App\Services\Watchlists\WatchlistResolver;
use Carbon\Carbon;
use Livewire\Component;

class Show extends Component
{
    public string $symbol;

    public string $canonicalSymbol = '';

    public string $assetType = InstrumentClassifier::TYPE_STOCK;

    public array $instrumentMeta = [];

    public ?Stock $stock = null;

    public ?int $selectedWatchlistId = null;

    public ?string $watchlistStatus = null;

    public ?array $quote = null;

    public ?array $profile = null;

    public ?StockBuySetupAlert $latestSetupAlert = null;

    public ?StockBuySetupAlert $activeSetupAlert = null;

    public ?string $selectedSetupType = null;

    /**
     * @var \Illuminate\Support\Collection<int, StockBuySetupAlert>
     */
    public $setupAlertsByType;

    public array $setupScoreBreakdown = [];

    /**
     * @var array<int, array{time: int, open: float, high: float, low: float, close: float, volume: float}>
     */
    public array $candles = [];

    public ?string $candleError = null;

    public ?string $priceType = null;

    public array $newsItems = [];

    public array $newsMarkers = [];

    public array $newsCategories = [];

    public bool $newsEnabled = true;

    public string $newsStatus = InstrumentNewsService::STATUS_AVAILABLE;

    public ?string $newsStatusMessage = null;

    public ?int $newsFromTimestamp = null;

    public ?int $newsToTimestamp = null;

    public function mount(
        string $symbol,
        MarketDataProvider $provider,
        StockBuySetupScorer $scorer,
        StockChartService $chartService,
        ?InstrumentClassifier $classifier = null,
        ?InstrumentNewsService $newsService = null,
    ): void {
        $this->symbol = strtoupper(trim($symbol));
        $this->canonicalSymbol = strtolower($this->symbol);

        // Reject invalid symbols safely
        if (! preg_match('/^[A-Za-z0-9_.\-]{1,20}$/', $this->symbol)) {
            abort(404, 'Invalid stock symbol.');
        }

        $classifier ??= app(InstrumentClassifier::class);
        $newsService ??= app(InstrumentNewsService::class);

        $authResolver = app(\App\Services\Auth\AuthorizationResolver::class);
        if ($classifier->isFutures($this->symbol)) {
            $this->symbol = $classifier->normalizeFuturesSymbol($this->symbol);
            $this->canonicalSymbol = strtolower($this->symbol);

            if (! $authResolver->canAccessFutures(\Illuminate\Support\Facades\Auth::user())) {
                abort(403, 'Access denied: Futures Subscriber role required.');
            }
            app(\App\Services\Dashboard\RecentFuturesService::class)->recordVisit(
                $this->symbol,
                \Illuminate\Support\Facades\Auth::user()
            );
        } elseif (! $authResolver->canAccessStocks(\Illuminate\Support\Facades\Auth::user())) {
            abort(403, 'Access denied: Equities access required.');
        }

        // 1. Locate local stock record if present
        $this->stock = Stock::where('symbol', $this->symbol)->first();

        // 2. Fetch company profile and live/delayed quote from market data provider
        try {
            $this->quote = $provider->quote($this->symbol);
        } catch (\Throwable) {
            $this->quote = null;
        }

        // Only query /profile when not already known to be a commodity futures symbol
        $isPreclassifiedFutures = $classifier->isFutures($this->symbol, $this->quote);
        if (! $isPreclassifiedFutures) {
            try {
                $this->profile = $provider->profile($this->symbol);
            } catch (\Throwable) {
                $this->profile = null;
            }
        }

        $this->instrumentMeta = $classifier->resolve($this->symbol, $this->quote, $this->profile);
        $this->assetType = $this->instrumentMeta['asset_type'] ?? InstrumentClassifier::TYPE_STOCK;

        if ($this->assetType === InstrumentClassifier::TYPE_STOCK) {
            $this->initializeWatchlistSelection();
        }

        // 3. Retrieve latest persisted setup alert and alerts by setup type
        $this->loadSetupAlerts($scorer);

        // 4. Retrieve approximately 1 year of daily candlestick history
        try {
            $candleResponse = $chartService->getCandles($this->symbol, '1day');
            $this->candles = $candleResponse['candles'] ?? [];
        } catch (MarketDataProviderException $e) {
            $this->candles = [];
            $this->candleError = $e->getCode() === 429
                ? 'Market data rate limit reached. Please retry in a moment.'
                : 'Market data provider is currently unavailable. Please retry shortly.';
        } catch (\Throwable) {
            $this->candles = [];
            $this->candleError = 'Failed to load chart data.';
        }

        // 5. Retrieve initial news timeline items and markers
        $this->newsEnabled = (bool) config('market_data.news.enabled', true);
        if (! $this->newsEnabled) {
            $this->newsItems = [];
            $this->newsMarkers = [];
            $this->newsCategories = [];
            $this->newsStatus = InstrumentNewsService::STATUS_DISABLED;
            $this->newsStatusMessage = 'Interactive news timeline is disabled by configuration.';
        } else {
            try {
                $newsPayload = $newsService->getNews($this->symbol, [
                    'limit' => (int) config('market_data.news.default_limit', 50),
                    'async' => (bool) config('market_data.news.async_on_page_load', false),
                ]);
                $this->newsItems = $newsPayload['items'] ?? [];
                $this->newsMarkers = $newsPayload['markers'] ?? [];
                $this->newsCategories = $newsPayload['available_categories'] ?? [];
                $this->newsStatus = (string) ($newsPayload['status'] ?? InstrumentNewsService::STATUS_AVAILABLE);
                $this->newsStatusMessage = $newsPayload['status_message'] ?? null;
                $this->newsFromTimestamp = isset($newsPayload['from_timestamp']) ? (int) $newsPayload['from_timestamp'] : null;
                $this->newsToTimestamp = isset($newsPayload['to_timestamp']) ? (int) $newsPayload['to_timestamp'] : null;
            } catch (\Throwable) {
                $this->newsItems = [];
                $this->newsMarkers = [];
                $this->newsCategories = $newsService->getAvailableCategories($this->assetType, $this->symbol);
                $this->newsStatus = InstrumentNewsService::STATUS_SERVICE_UNAVAILABLE;
                $this->newsStatusMessage = 'External news service is temporarily unavailable. Please retry shortly.';
            }
        }

        // Determine price type indicator
        if ($this->assetType === InstrumentClassifier::TYPE_FUTURES) {
            $unit = $this->priceUnit;
            if ($this->quote && isset($this->quote['price']) && is_numeric($this->quote['price'])) {
                $this->priceType = "Futures Quote ({$unit})";
            } elseif (! empty($this->candles)) {
                $this->priceType = "Continuous Futures ({$unit})";
            } else {
                $this->priceType = "Futures ({$unit})";
            }
        } elseif ($this->quote && isset($this->quote['price']) && is_numeric($this->quote['price'])) {
            $currency = $this->currencyCode;
            $this->priceType = "Market Quote ({$currency})";
        } elseif ($this->stock && $this->stock->last_price) {
            $this->priceType = 'Previous Close';
        } elseif (! empty($this->candles)) {
            $this->priceType = 'End-of-Day';
        } else {
            $this->priceType = null;
        }
    }

    public function getPriceUnitProperty(): string
    {
        return (string) ($this->instrumentMeta['price_unit'] ?? ($this->currencyCode.' / share'));
    }

    public function getCurrencyCodeProperty(): string
    {
        return (string) ($this->profile['currency']
            ?? $this->quote['currency']
            ?? $this->instrumentMeta['currency']
            ?? $this->stock?->currency?->currency_code
            ?? 'USD');
    }

    public function getCompanyNameProperty(): ?string
    {
        $name = $this->profile['company_name'] ?? $this->profile['name'] ?? null;
        if (! empty($name)) {
            return $name;
        }

        $quoteName = $this->quote['company_name'] ?? $this->quote['name'] ?? null;
        if (! empty($quoteName)) {
            return $quoteName;
        }

        if (! empty($this->instrumentMeta['name'])) {
            return $this->instrumentMeta['name'];
        }

        if ($this->stock && ! empty($this->stock->company_name)) {
            return $this->stock->company_name;
        }

        $alert = $this->activeSetupAlert ?? $this->latestSetupAlert;
        if ($alert && ! empty($alert->company_name)) {
            return $alert->company_name;
        }

        return null;
    }

    public function getExchangeProperty(): ?string
    {
        $exchange = $this->profile['exchange'] ?? null;
        if (! empty($exchange)) {
            return $exchange;
        }

        $quoteEx = $this->quote['exchange'] ?? null;
        if (! empty($quoteEx)) {
            return $quoteEx;
        }

        if (! empty($this->instrumentMeta['exchange'])) {
            return $this->instrumentMeta['exchange'];
        }

        if ($this->stock && $this->stock->exchange) {
            return $this->stock->exchange->value;
        }

        $alert = $this->activeSetupAlert ?? $this->latestSetupAlert;
        if ($alert && ! empty($alert->exchange)) {
            return $alert->exchange;
        }

        return null;
    }

    public function getCurrentPriceProperty(): ?float
    {
        if ($this->quote && isset($this->quote['price']) && is_numeric($this->quote['price'])) {
            return (float) $this->quote['price'];
        }

        if ($this->stock && $this->stock->last_price) {
            return (float) $this->stock->last_price->toDecimal();
        }

        if (! empty($this->candles)) {
            $lastCandle = end($this->candles);

            return (float) $lastCandle['close'];
        }

        return null;
    }

    public function getPriceChangeProperty(): ?float
    {
        if ($this->quote && isset($this->quote['daily_change']) && is_numeric($this->quote['daily_change'])) {
            return (float) $this->quote['daily_change'];
        }

        if ($this->stock && $this->stock->daily_change) {
            return (float) $this->stock->daily_change->toDecimal();
        }

        return null;
    }

    public function getPriceChangePercentProperty(): ?float
    {
        if ($this->quote && isset($this->quote['daily_change_percent']) && is_numeric($this->quote['daily_change_percent'])) {
            return (float) $this->quote['daily_change_percent'];
        }

        if ($this->stock && $this->stock->daily_change_percent !== null) {
            return $this->stock->daily_change_percent / 10000;
        }

        return null;
    }

    public function getVolumeProperty(): ?float
    {
        if ($this->quote && isset($this->quote['volume']) && is_numeric($this->quote['volume'])) {
            return (float) $this->quote['volume'];
        }

        if ($this->stock && $this->stock->volume !== null) {
            return (float) $this->stock->volume;
        }

        if (! empty($this->candles)) {
            $lastCandle = end($this->candles);

            return (float) $lastCandle['volume'];
        }

        return null;
    }

    public function getMarketCapProperty(): ?float
    {
        if ($this->quote && isset($this->quote['market_cap']) && is_numeric($this->quote['market_cap'])) {
            return (float) $this->quote['market_cap'];
        }

        if ($this->profile && isset($this->profile['market_cap']) && is_numeric($this->profile['market_cap'])) {
            return (float) $this->profile['market_cap'];
        }

        $alert = $this->activeSetupAlert ?? $this->latestSetupAlert;
        if ($alert && $alert->market_cap !== null) {
            return (float) $alert->market_cap;
        }

        return null;
    }

    public function getMarketDataTimestampProperty(): ?string
    {
        if (! empty($this->quote['timestamp']) && is_numeric($this->quote['timestamp'])) {
            $ts = (int) $this->quote['timestamp'];
            $ts = $ts > 100_000_000_000 ? (int) floor($ts / 1000) : $ts;

            return Carbon::createFromTimestampUTC($ts)->setTimezone('America/New_York')->format('Y-m-d H:i:s T');
        }

        // Try to derive timestamp from candle data if available
        if (! empty($this->candles)) {
            $lastCandle = end($this->candles);

            return Carbon::createFromTimestamp($lastCandle['time'])->toDateString();
        }

        // Fallback to stock record last check
        if ($this->stock && $this->stock->last_checked_at) {
            return $this->stock->last_checked_at->toDateTimeString();
        }

        return null;
    }

    public function loadSetupAlerts(?StockBuySetupScorer $scorer = null): void
    {
        $alerts = StockBuySetupAlert::where('symbol', $this->symbol)
            ->orderByDesc('spike_date')
            ->orderByDesc('id')
            ->get();

        $this->setupAlertsByType = $alerts->unique('setup_type')->values();

        $overallLatest = $this->setupAlertsByType->first();

        if ($this->selectedSetupType !== null) {
            $this->activeSetupAlert = $this->setupAlertsByType
                ->first(fn ($alert) => strtolower((string) $alert->setup_type) === strtolower((string) $this->selectedSetupType));
        }

        if (! $this->activeSetupAlert) {
            $this->activeSetupAlert = $overallLatest;
            $this->selectedSetupType = $overallLatest?->setup_type;
        }

        $this->latestSetupAlert = $this->activeSetupAlert;

        $this->updateBreakdown($scorer);
    }

    public function selectSetupType(string $type, ?StockBuySetupScorer $scorer = null): void
    {
        $this->selectedSetupType = trim($type);
        $this->loadSetupAlerts($scorer);
    }

    public function toggleSetupType(string $type, ?StockBuySetupScorer $scorer = null): void
    {
        $this->selectSetupType($type, $scorer);
    }

    public function setSetupType(string $type, ?StockBuySetupScorer $scorer = null): void
    {
        $this->selectSetupType($type, $scorer);
    }

    public function updatedSelectedSetupType(string $value): void
    {
        $this->selectSetupType($value);
    }

    public function updateBreakdown(?StockBuySetupScorer $scorer = null): void
    {
        if (! $this->activeSetupAlert) {
            $this->setupScoreBreakdown = [];

            return;
        }

        $scorer = $scorer ?? app(StockBuySetupScorer::class);
        try {
            $this->setupScoreBreakdown = $scorer->breakdown($this->activeSetupAlert);
        } catch (\Throwable) {
            $this->setupScoreBreakdown = [];
        }
    }

    public function setTimezone(string $timezone, ?StockChartService $chartService = null): void
    {
        $timezone = trim($timezone);
        if ($timezone === 'exchange') {
            $timezone = 'America/New_York';
        }

        $user = auth()->user();
        if ($user && in_array($timezone, timezone_identifiers_list(), true)) {
            $user->update(['timezone' => $timezone]);
        }

        $chartService = $chartService ?? app(StockChartService::class);
        $chartService->clearCandlesCache($this->symbol);

        try {
            $candleResponse = $chartService->getCandles($this->symbol, '1day');
            $this->candles = $candleResponse['candles'] ?? [];
        } catch (\Throwable) {
            // Keep existing candles if refresh fails
        }

        $this->dispatch('timezone-updated', timezone: $timezone);
    }

    public function updatedSelectedWatchlistId($value): void
    {
        $this->watchlistStatus = null;
        $this->resetErrorBag('selectedWatchlistId');
        $this->resetErrorBag('watchlist');

        if ($value === null || $value === '') {
            $this->selectedWatchlistId = null;
            session()->forget($this->watchlistSelectionSessionKey());

            return;
        }

        $watchlist = Watchlist::find((int) $value);
        if (! $watchlist) {
            $this->selectedWatchlistId = null;
            session()->forget($this->watchlistSelectionSessionKey());

            return;
        }

        $this->authorize('update', $watchlist);
        $this->selectedWatchlistId = $watchlist->id;
        session()->put($this->watchlistSelectionSessionKey(), $watchlist->id);
    }

    public function addStockToWatchlist(StockProvisioner $provisioner): void
    {
        $context = $this->resolveStockWatchlistActionContext();
        if (! $context) {
            return;
        }

        ['symbol' => $symbol, 'watchlist' => $watchlist] = $context;

        $stock = Stock::where('symbol', $symbol)->first();
        if (! $stock) {
            $exchange = Exchange::tryFrom(strtoupper((string) $this->exchange))?->value;
            $stock = $provisioner->findOrCreate(
                $symbol,
                $exchange,
                $this->companyName ?: $symbol,
            );

            $currency = Currency::tryFrom(strtoupper($this->currencyCode));
            if ($currency && $stock->currency !== $currency) {
                $stock->currency = $currency;
                $stock->save();
            }
        }

        if ($watchlist->items()->where('stock_id', $stock->id)->exists()) {
            $this->addError('watchlist', __('This stock is already in the watchlist.'));

            return;
        }

        WatchlistItem::create([
            'watchlist_id' => $watchlist->id,
            'stock_id' => $stock->id,
            'moat_level' => MoatLevel::Medium->value,
            'currency' => $stock->currency->value,
        ]);

        $this->watchlistStatus = __('Stock added to watchlist.');
        $this->resetErrorBag('selectedWatchlistId');
        $this->resetErrorBag('watchlist');
    }

    public function removeStockFromWatchlist(): void
    {
        $context = $this->resolveStockWatchlistActionContext();
        if (! $context) {
            return;
        }

        ['symbol' => $symbol, 'watchlist' => $watchlist] = $context;

        $stock = Stock::where('symbol', $symbol)->first();
        if ($stock) {
            $item = WatchlistItem::query()
                ->where('watchlist_id', $watchlist->id)
                ->where('stock_id', $stock->id)
                ->first();

            $item?->delete();
        }

        $this->watchlistStatus = __('Stock removed from watchlist.');
        $this->resetErrorBag('selectedWatchlistId');
        $this->resetErrorBag('watchlist');
    }

    /**
     * @return array{symbol: string, watchlist: Watchlist}|null
     */
    private function resolveStockWatchlistActionContext(): ?array
    {
        $symbol = strtoupper(trim($this->symbol));
        if (! preg_match('/^[A-Za-z0-9_.\-]{1,20}$/', $symbol)) {
            $this->addError('watchlist', __('Invalid stock symbol.'));

            return null;
        }

        $authResolver = app(\App\Services\Auth\AuthorizationResolver::class);
        if (
            $this->assetType !== InstrumentClassifier::TYPE_STOCK
            || app(InstrumentClassifier::class)->isFutures($symbol)
            || ! $authResolver->canAccessStocks(auth()->user())
        ) {
            abort(403);
        }

        if (! $this->selectedWatchlistId) {
            $this->addError('selectedWatchlistId', __('Select a watchlist first.'));

            return null;
        }

        $watchlist = Watchlist::findOrFail($this->selectedWatchlistId);
        $this->authorize('update', $watchlist);

        return ['symbol' => $symbol, 'watchlist' => $watchlist];
    }

    private function initializeWatchlistSelection(): void
    {
        $watchlists = $this->editableWatchlists();
        $rememberedId = session($this->watchlistSelectionSessionKey());
        $remembered = $rememberedId ? $watchlists->firstWhere('id', (int) $rememberedId) : null;

        if ($remembered) {
            $this->selectedWatchlistId = $remembered->id;

            return;
        }

        if ($rememberedId) {
            session()->forget($this->watchlistSelectionSessionKey());
        }

        $default = app(WatchlistResolver::class)->resolveForUser(auth()->user());
        $editableDefault = $default ? $watchlists->firstWhere('id', $default->id) : null;
        $this->selectedWatchlistId = ($editableDefault ?? $watchlists->first())?->id;
    }

    private function editableWatchlists(): \Illuminate\Support\Collection
    {
        $user = auth()->user();
        if (! $user) {
            return collect();
        }

        return Watchlist::query()
            ->where(function ($query) use ($user) {
                $query->where(function ($query) use ($user) {
                    $query->where('user_id', $user->id)->where('is_global', false);
                })->orWhere('is_global', true);
            })
            ->orderBy('name')
            ->get()
            ->filter(fn (Watchlist $watchlist) => $user->can('update', $watchlist))
            ->values();
    }

    private function watchlistSelectionSessionKey(): string
    {
        return 'stocks.watchlist_selection.'.auth()->id();
    }

    public function render(): \Illuminate\Contracts\View\View
    {
        $stock = $this->selectedWatchlistId
            ? Stock::query()->where('symbol', strtoupper(trim($this->symbol)))->first()
            : null;

        $managementSnapshot = null;
        $managementHistory = collect();
        $governanceRiskEvents = collect();
        $managementStale = false;
        $managementNextEligibleAt = null;
        if (
            $this->assetType === InstrumentClassifier::TYPE_STOCK
            && \Illuminate\Support\Facades\Schema::hasTable('management_score_snapshots')
        ) {
            $managementSnapshot = ManagementScoreSnapshot::query()
                ->where('symbol', strtoupper(trim($this->symbol)))
                ->orderByDesc('calculated_at')
                ->orderByDesc('id')
                ->first();
            $managementHistory = ManagementScoreSnapshot::query()
                ->where('symbol', strtoupper(trim($this->symbol)))
                ->orderByDesc('calculated_at')
                ->limit(8)
                ->get();
            $managementState = \Illuminate\Support\Facades\Schema::hasTable('management_score_states')
                ? ManagementScoreState::query()->where('symbol', strtoupper(trim($this->symbol)))->first()
                : null;
            $managementStale = $managementState?->last_error !== null;
            $managementNextEligibleAt = app(ManagementScoreService::class)->nextEligibleAt($this->symbol);
        }
        if (
            $this->assetType === InstrumentClassifier::TYPE_STOCK
            && \Illuminate\Support\Facades\Schema::hasTable('corporate_governance_risk_events')
        ) {
            $governanceRiskEvents = CorporateGovernanceRiskEvent::query()
                ->where('symbol', strtoupper(trim($this->symbol)))
                ->where('is_resolved', false)
                ->orderByDesc('detected_date')
                ->get();
        }

        return view('livewire.stocks.show', [
            'watchlists' => $this->assetType === InstrumentClassifier::TYPE_STOCK
                ? $this->editableWatchlists()
                : collect(),
            'isWatched' => $stock && $this->selectedWatchlistId
                ? WatchlistItem::query()
                    ->where('watchlist_id', $this->selectedWatchlistId)
                    ->where('stock_id', $stock->id)
                    ->exists()
                : false,
            'managementSnapshot' => $managementSnapshot,
            'managementHistory' => $managementHistory,
            'managementStale' => $managementStale,
            'managementNextEligibleAt' => $managementNextEligibleAt,
            'governanceRiskEvents' => $governanceRiskEvents,
        ]);
    }
}
