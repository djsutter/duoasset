<?php

namespace App\Livewire\Watchlists;

use App\Enums\MoatLevel;
use App\Livewire\Watchlists\Concerns\ClampsGuestScoringPagination;
use App\Models\StockBuySetupAlert;
use App\Models\Watchlist;
use App\Models\WatchlistItem;
use App\Services\Stocks\Algorithms\BuySetupAlgorithmRegistry;
use App\Services\Stocks\BuySetupConfigService;
use App\Services\Stocks\StockBuySetupScorer;
use App\Services\Stocks\StockProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;

class StockBuySetups extends Component
{
    use ClampsGuestScoringPagination;

    #[Url(as: 'type')]
    public ?string $setupType = null;

    #[Url(as: 'min_score')]
    public ?string $minScore = null;

    #[Url(as: 'min_mcap')]
    public ?string $minMarketCap = null;

    #[Url(as: 'exchange')]
    public ?string $exchange = null;

    #[Url(as: 'market_cap_category')]
    public ?string $marketCapCategory = null;

    #[Url(as: 'from')]
    public ?string $dateFrom = null;

    #[Url(as: 'to')]
    public ?string $dateTo = null;

    #[Url(as: 'unwatched_only')]
    public bool $unwatchedOnly = false;

    #[Url(as: 'bonus_type')]
    public string $bonusType = 'any';

    /** Latest spike for each symbol/setup type, or every historical detection. */
    #[Url(as: 'history')]
    public string $historyView = 'latest';

    #[Url(as: 'symbol')]
    public ?string $symbol = null;

    #[Url(as: 'company')]
    public ?string $company = null;

    #[Url(as: 'sort')]
    public string $sortBy = 'setup_score';

    #[Url(as: 'dir')]
    public string $sortDirection = 'desc';

    public ?string $flash = null;

    public bool $configModalOpen = false;

    public string $configTab = 'types';

    public array $configState = [];

    public string $selectedConfigSetupType = 'heartbeat_consolidation_spike';

    public string $newSetupTypeKey = '';

    public string $newSetupTypeLabel = '';

    /** @var array<string, string> */
    public array $algorithmOptions = [];

    public ?string $configFlash = null;

    public function mount(): void
    {
        $this->minScore ??= (string) app(BuySetupConfigService::class)->getMinSetupScore();
    }

    public function updating(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->setupType = null;
        $this->minScore = (string) app(BuySetupConfigService::class)->getMinSetupScore();
        $this->minMarketCap = null;
        $this->exchange = null;
        $this->marketCapCategory = null;
        $this->dateFrom = null;
        $this->dateTo = null;
        $this->unwatchedOnly = false;
        $this->bonusType = 'any';
        $this->historyView = 'latest';
        $this->symbol = null;
        $this->company = null;
        $this->sortBy = 'setup_score';
        $this->sortDirection = 'desc';
        $this->resetPage();
    }

    public function openConfigModal(): void
    {
        $configService = app(BuySetupConfigService::class);
        $this->configState = $configService->getConfig();
        $this->configState['exchanges_text'] = implode(', ', (array) ($this->configState['exchanges'] ?? []));
        $this->configState['benchmark_symbols_text'] = implode(', ', (array) ($this->configState['benchmark_symbols'] ?? []));
        $this->algorithmOptions = BuySetupAlgorithmRegistry::options();

        $types = array_keys($this->configState['setup_types'] ?? []);
        if (! in_array($this->selectedConfigSetupType, $types, true)) {
            $this->selectedConfigSetupType = $types[0] ?? 'heartbeat_consolidation_spike';
        }

        $this->configFlash = null;
        $this->newSetupTypeKey = '';
        $this->newSetupTypeLabel = '';
        $this->configModalOpen = true;
    }

    public function closeConfigModal(): void
    {
        $this->configModalOpen = false;
        $this->configFlash = null;
    }

    public function selectConfigSetupType(string $key): void
    {
        if (isset($this->configState['setup_types'][$key])) {
            $this->selectedConfigSetupType = $key;
            $this->configFlash = null;
        }
    }

    public function updatedSelectedConfigSetupType(): void
    {
        $this->configFlash = null;
    }

    public function updated(string $name, mixed $value): void
    {
        if (preg_match('/^configState\.setup_types\.([^.]+)\.score_weights\.book_value\.weight$/', $name, $matches)) {
            $type = $matches[1];
            if (isset($this->configState['setup_types'][$type])) {
                $this->configState['setup_types'][$type]['BOOK_VALUE_WEIGHT'] = $value;
            }
        } elseif (preg_match('/^configState\.setup_types\.([^.]+)\.BOOK_VALUE_WEIGHT$/', $name, $matches)) {
            $type = $matches[1];
            if (isset($this->configState['setup_types'][$type])) {
                $this->configState['setup_types'][$type]['score_weights']['book_value']['weight'] = $value;
            }
        }
    }

    public function addSetupType(): void
    {
        $this->validate([
            'newSetupTypeKey' => 'required|string|min:2|max:50',
            'newSetupTypeLabel' => 'required|string|min:2|max:100',
        ]);

        $key = Str::slug($this->newSetupTypeKey, '_');

        if (isset($this->configState['setup_types'][$key])) {
            $this->addError('newSetupTypeKey', 'This setup type key already exists.');

            return;
        }

        $configService = app(BuySetupConfigService::class);
        $newType = $configService->createDefaultSetupType($key, $this->newSetupTypeLabel);

        $this->configState['setup_types'][$key] = $newType;
        $this->selectedConfigSetupType = $key;
        $this->newSetupTypeKey = '';
        $this->newSetupTypeLabel = '';
        $this->configFlash = "Setup type '{$newType['label']}' added.";
    }

    public function removeSetupType(string $key): void
    {
        if ($key === 'heartbeat_consolidation_spike') {
            $this->configFlash = 'The default setup type cannot be deleted.';

            return;
        }

        unset($this->configState['setup_types'][$key]);
        $types = array_keys($this->configState['setup_types'] ?? []);
        $this->selectedConfigSetupType = $types[0] ?? 'heartbeat_consolidation_spike';
        $this->configFlash = 'Setup type removed.';
    }

    public function addPriorYearRevenuePenalty(?string $setupType = null): void
    {
        $type = $setupType ?: $this->selectedConfigSetupType;
        if (! isset($this->configState['setup_types'][$type])) {
            return;
        }

        $penalties = $this->configState['setup_types'][$type]['prior_year_revenue_penalties'] ?? [];
        if (! is_array($penalties)) {
            $penalties = [];
        }

        if (count($penalties) >= 10) {
            $this->configFlash = 'A maximum of 10 prior-year revenue penalty levels is allowed.';

            return;
        }

        $penalties[] = [
            'threshold' => 100000,
            'penalty_pct' => 25,
        ];

        $this->configState['setup_types'][$type]['prior_year_revenue_penalties'] = $penalties;
        $this->configFlash = null;
    }

    public function removePriorYearRevenuePenalty(int $index, ?string $setupType = null): void
    {
        $type = $setupType ?: $this->selectedConfigSetupType;
        if (! isset($this->configState['setup_types'][$type]['prior_year_revenue_penalties'][$index])) {
            return;
        }

        unset($this->configState['setup_types'][$type]['prior_year_revenue_penalties'][$index]);
        $this->configState['setup_types'][$type]['prior_year_revenue_penalties'] = array_values(
            $this->configState['setup_types'][$type]['prior_year_revenue_penalties']
        );
        $this->configFlash = null;
    }

    public function saveConfig(): void
    {
        if (! $this->operatingMarginExpansionThresholdsAreValid()) {
            $this->configFlash = 'Operating Margin Expansion thresholds must be positive and strictly increasing (25 < 50 < 75 < 100 point thresholds).';

            return;
        }

        if (! $this->marginExpansionThresholdsAreValid('fcf_margin_expansion_thresholds')) {
            $this->configFlash = 'FCF Margin Expansion thresholds must be positive and strictly increasing (25 < 50 < 75 < 100 point thresholds).';

            return;
        }

        if (! $this->growthSynergyBonusIsValid()) {
            $this->configFlash = 'Growth Synergy Bonus: max points and minimum Sales YoY must be >= 0, each threshold must be between 0 and 100, and medium < strong < exceptional.';

            return;
        }

        if (! $this->ignitionBonusIsValid()) {
            $this->configFlash = 'Ignition Bonus: bonus points >= 0, min base days >= 1, min volume dry-up between 0 and 100%, relative volume > 0, price gain >= 0%, full bonus gain >= 0%, and zero bonus gain > full bonus gain.';

            return;
        }

        if (! $this->marketCapRangesAreValid()) {
            $this->configFlash = 'Minimum Market Cap must be >= 0, Maximum Market Cap must be > 0, and Minimum Market Cap must not exceed Maximum Market Cap.';

            return;
        }

        if (! $this->bookValueConfigIsValid()) {
            $this->configFlash = 'Book Value configuration requires BOOK_VALUE_WEIGHT >= 0 and 0 < AMAZING_BOOK_VALUE < EXCEPTIONAL_BOOK_VALUE.';

            return;
        }

        if (! $this->managementQualitySettingsAreValid()) {
            $this->configFlash = 'Management Quality Score weight and minimum score must be between 0 and 100.';

            return;
        }

        $configService = app(BuySetupConfigService::class);

        if (isset($this->configState['exchanges_text'])) {
            $this->configState['exchanges'] = array_values(array_filter(array_map('trim', explode(',', (string) $this->configState['exchanges_text']))));
        }
        if (isset($this->configState['benchmark_symbols_text'])) {
            $this->configState['benchmark_symbols'] = array_values(array_filter(array_map('trim', explode(',', (string) $this->configState['benchmark_symbols_text']))));
        }

        $saved = $configService->saveConfig($this->configState);
        $this->configState = $saved;
        $this->configState['exchanges_text'] = implode(', ', (array) ($this->configState['exchanges'] ?? []));
        $this->configState['benchmark_symbols_text'] = implode(', ', (array) ($this->configState['benchmark_symbols'] ?? []));

        $this->configFlash = 'Buy setup configuration saved successfully.';
        $this->flash = 'Buy setup configuration updated.';
    }

    /**
     * Reject invalid Operating Margin Expansion threshold configurations
     * (non-numeric, non-positive, or not strictly increasing) before they
     * are ever persisted, rather than silently falling back server-side.
     */
    private function operatingMarginExpansionThresholdsAreValid(): bool
    {
        return $this->marginExpansionThresholdsAreValid('operating_margin_expansion_thresholds');
    }

    /**
     * Reject invalid margin-expansion threshold configurations (non-numeric,
     * non-positive, or not strictly increasing) before they are ever
     * persisted, rather than silently falling back server-side. Shared by
     * Operating Margin Expansion and FCF Margin Expansion thresholds.
     */
    private function marginExpansionThresholdsAreValid(string $configKey): bool
    {
        $types = (array) ($this->configState['setup_types'] ?? []);

        foreach ($types as $type) {
            $thresholds = $type[$configKey] ?? null;
            if (! is_array($thresholds)) {
                continue;
            }

            $keys = ['threshold_25', 'threshold_50', 'threshold_75', 'threshold_100'];
            $values = [];
            foreach ($keys as $key) {
                if (! isset($thresholds[$key]) || ! is_numeric($thresholds[$key])) {
                    return false;
                }
                $values[$key] = (float) $thresholds[$key];
            }

            if (! (
                $values['threshold_25'] > 0
                && $values['threshold_25'] < $values['threshold_50']
                && $values['threshold_50'] < $values['threshold_75']
                && $values['threshold_75'] < $values['threshold_100']
            )) {
                return false;
            }
        }

        return true;
    }

    /**
     * Reject invalid Growth Synergy Bonus configurations before they are
     * ever persisted, rather than silently falling back server-side.
     */
    private function growthSynergyBonusIsValid(): bool
    {
        $types = (array) ($this->configState['setup_types'] ?? []);

        foreach ($types as $type) {
            $bonus = $type['growth_synergy_bonus'] ?? null;
            if (! is_array($bonus)) {
                continue;
            }

            $keys = ['max_points', 'min_sales_yoy', 'medium_threshold', 'strong_threshold', 'exceptional_threshold'];
            $values = [];
            foreach ($keys as $key) {
                if (! isset($bonus[$key]) || ! is_numeric($bonus[$key])) {
                    return false;
                }
                $values[$key] = (float) $bonus[$key];
            }

            if ($values['max_points'] < 0 || $values['min_sales_yoy'] < 0) {
                return false;
            }

            foreach (['medium_threshold', 'strong_threshold', 'exceptional_threshold'] as $key) {
                if ($values[$key] < 0 || $values[$key] > 100) {
                    return false;
                }
            }

            if (! ($values['medium_threshold'] < $values['strong_threshold'] && $values['strong_threshold'] < $values['exceptional_threshold'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Reject invalid Ignition Bonus configurations before they are ever
     * persisted, rather than silently falling back server-side.
     */
    private function ignitionBonusIsValid(): bool
    {
        $types = (array) ($this->configState['setup_types'] ?? []);

        foreach ($types as $type) {
            $bonus = $type['ignition_bonus'] ?? null;
            if (! is_array($bonus)) {
                continue;
            }

            $numericKeys = [
                'bonus_points',
                'min_base_days',
                'min_volume_dry_up_pct',
                'price_led_min_relative_volume',
                'price_led_min_price_change_pct',
                'volume_led_min_relative_volume',
                'volume_led_min_price_change_pct',
                'full_bonus_max_post_gain_pct',
                'zero_bonus_post_gain_pct',
            ];
            $values = [];
            foreach ($numericKeys as $key) {
                if (! isset($bonus[$key]) || ! is_numeric($bonus[$key])) {
                    return false;
                }
                $values[$key] = (float) $bonus[$key];
            }

            if ($values['bonus_points'] < 0 || $values['min_base_days'] < 1) {
                return false;
            }

            if ($values['min_volume_dry_up_pct'] < 0 || $values['min_volume_dry_up_pct'] > 100) {
                return false;
            }

            if ($values['price_led_min_relative_volume'] <= 0 || $values['price_led_min_price_change_pct'] < 0) {
                return false;
            }

            if ($values['volume_led_min_relative_volume'] <= 0 || $values['volume_led_min_price_change_pct'] < 0) {
                return false;
            }

            if ($values['full_bonus_max_post_gain_pct'] < 0 || $values['zero_bonus_post_gain_pct'] <= $values['full_bonus_max_post_gain_pct']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Reject invalid per-setup-type market-cap ranges (non-numeric,
     * min_market_cap < 0, max_market_cap <= 0, or min > max) before they
     * are ever persisted, rather than silently falling back server-side.
     */
    private function marketCapRangesAreValid(): bool
    {
        if (array_key_exists('min_market_cap', $this->configState) && array_key_exists('max_market_cap', $this->configState)) {
            if (! is_numeric($this->configState['min_market_cap']) || ! is_numeric($this->configState['max_market_cap'])) {
                return false;
            }

            $globalMin = (float) $this->configState['min_market_cap'];
            $globalMax = (float) $this->configState['max_market_cap'];

            if ($globalMin < 0 || $globalMax <= 0 || $globalMin > $globalMax) {
                return false;
            }
        }

        $types = (array) ($this->configState['setup_types'] ?? []);

        foreach ($types as $type) {
            if (! array_key_exists('min_market_cap', $type) && ! array_key_exists('max_market_cap', $type)) {
                continue;
            }

            if (! is_numeric($type['min_market_cap'] ?? null) || ! is_numeric($type['max_market_cap'] ?? null)) {
                return false;
            }

            $min = (float) $type['min_market_cap'];
            $max = (float) $type['max_market_cap'];

            if ($min < 0 || $max <= 0 || $min > $max) {
                return false;
            }
        }

        return true;
    }

    /**
     * Reject invalid Book Value configurations before they are persisted:
     * - BOOK_VALUE_WEIGHT >= 0 (and score_weights.book_value.weight >= 0)
     * - 0 < AMAZING_BOOK_VALUE < EXCEPTIONAL_BOOK_VALUE
     */
    private function bookValueConfigIsValid(): bool
    {
        $types = (array) ($this->configState['setup_types'] ?? []);

        foreach ($types as $type) {
            if (! is_array($type)) {
                continue;
            }

            if (array_key_exists('BOOK_VALUE_WEIGHT', $type)) {
                if (! is_numeric($type['BOOK_VALUE_WEIGHT']) || (float) $type['BOOK_VALUE_WEIGHT'] < 0) {
                    return false;
                }
            }

            $swBv = $type['score_weights']['book_value'] ?? null;
            if (is_array($swBv) && array_key_exists('weight', $swBv)) {
                if (! is_numeric($swBv['weight']) || (float) $swBv['weight'] < 0) {
                    return false;
                }
            } elseif ($swBv !== null && ! is_array($swBv)) {
                if (! is_numeric($swBv) || (float) $swBv < 0) {
                    return false;
                }
            }

            $hasAmazing = array_key_exists('AMAZING_BOOK_VALUE', $type);
            $hasExceptional = array_key_exists('EXCEPTIONAL_BOOK_VALUE', $type);

            if ($hasAmazing || $hasExceptional) {
                $rawAmazing = $type['AMAZING_BOOK_VALUE'] ?? BuySetupConfigService::AMAZING_BOOK_VALUE;
                $rawExceptional = $type['EXCEPTIONAL_BOOK_VALUE'] ?? BuySetupConfigService::EXCEPTIONAL_BOOK_VALUE;

                if (! is_numeric($rawAmazing) || ! is_numeric($rawExceptional)) {
                    return false;
                }

                $amazing = (float) $rawAmazing;
                $exceptional = (float) $rawExceptional;

                if (! is_finite($amazing) || ! is_finite($exceptional) || $amazing <= 0.0 || $amazing >= $exceptional) {
                    return false;
                }
            }
        }

        return true;
    }

    private function managementQualitySettingsAreValid(): bool
    {
        foreach ((array) ($this->configState['setup_types'] ?? []) as $type) {
            $weight = $type['score_weights']['management_quality']['weight'] ?? 20;
            $minimum = $type['minimum_management_score'] ?? 0;
            if (! is_numeric($weight) || (int) $weight < 0 || (int) $weight > 100) {
                return false;
            }
            if (filter_var($minimum, FILTER_VALIDATE_INT) === false || (int) $minimum < 0 || (int) $minimum > 100) {
                return false;
            }
        }

        return true;
    }

    public function resetConfigToDefaults(): void
    {
        $configService = app(BuySetupConfigService::class);
        $defaults = $configService->resetToDefaults();
        $this->configState = $defaults;
        $this->configState['exchanges_text'] = implode(', ', (array) ($this->configState['exchanges'] ?? []));
        $this->configState['benchmark_symbols_text'] = implode(', ', (array) ($this->configState['benchmark_symbols'] ?? []));
        $this->selectedConfigSetupType = 'heartbeat_consolidation_spike';
        $this->configFlash = 'Configuration reset to default values.';
    }

    public function sortByColumn(string $column): void
    {
        $allowed = ['symbol', 'company_name', 'setup_score', 'heartbeat_score', 'detected_at', 'spike_date'];

        if (! in_array($column, $allowed, true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'desc';
        }

        $this->resetPage();
    }

    public function addToWatchlist(int $alertId): void
    {
        $alert = StockBuySetupAlert::findOrFail($alertId);
        $userId = auth()->id();

        if (! $userId) {
            $this->flash = 'You must be signed in.';

            return;
        }

        $stocks = app(StockProvisioner::class);

        DB::transaction(function () use ($alert, $userId, $stocks) {
            $watchlist = Watchlist::firstOrCreate(
                ['user_id' => $userId, 'name' => 'Setup'],
                [
                    'description' => 'Auto-created from Stock Buy Setup scanner.',
                    'is_default' => false,
                ],
            );

            $stock = $stocks->findOrCreate($alert->symbol, $alert->exchange, $alert->company_name);

            $existing = WatchlistItem::query()
                ->where('watchlist_id', $watchlist->id)
                ->where('stock_id', $stock->id)
                ->first();

            if ($existing) {
                $this->flash = "Already watching {$alert->symbol}.";

                return;
            }

            WatchlistItem::create([
                'watchlist_id' => $watchlist->id,
                'stock_id' => $stock->id,
                'currency' => $stock->currency->value,
                'moat_level' => MoatLevel::Medium->value,
                'notes' => 'Buy setup ['.$alert->setup_type.'] ('.$alert->setup_score.'/100): '.$alert->reason_summary,
            ]);

            $this->flash = "Added {$alert->symbol} to Setup watchlist.";
        });
    }

    public function render()
    {
        $minScore = is_numeric($this->minScore) ? (int) $this->minScore : null;
        $minMcap = is_numeric($this->minMarketCap) ? (int) $this->minMarketCap : null;

        $watchedSymbols = collect();
        if (auth()->check()) {
            $watchedSymbols = DB::table('watchlist_items')
                ->join('watchlists', 'watchlist_items.watchlist_id', '=', 'watchlists.id')
                ->join('stocks', 'watchlist_items.stock_id', '=', 'stocks.id')
                ->where('watchlists.user_id', auth()->id())
                ->pluck('stocks.symbol')
                ->map(fn ($s) => strtoupper((string) $s));
        }

        // Apply recency to the entire alert universe BEFORE score/date/bonus
        // filters: an older high-scoring detection must never replace a newer
        // low-scoring detection when a minimum score filter is active.
        // The newest spike date wins; ID resolves same-day ties deterministically.
        $query = StockBuySetupAlert::query();
        if ($this->historyView !== 'all') {
            $query->whereNotExists(function ($newer) {
                $newer->selectRaw('1')
                    ->from('stock_buy_setup_alerts as newer')
                    ->whereColumn('newer.symbol', 'stock_buy_setup_alerts.symbol')
                    ->whereColumn('newer.setup_type', 'stock_buy_setup_alerts.setup_type')
                    ->where(function ($recency) {
                        $recency->whereColumn('newer.spike_date', '>', 'stock_buy_setup_alerts.spike_date')
                            ->orWhere(function ($sameDate) {
                                $sameDate->whereColumn('newer.spike_date', '=', 'stock_buy_setup_alerts.spike_date')
                                    ->whereColumn('newer.id', '>', 'stock_buy_setup_alerts.id');
                            });
                    });
            });
        }

        $query
            ->when($this->symbol, fn ($q) => $q->where('symbol', 'like', $this->symbol.'%'))
            ->when($this->company, fn ($q) => $q->where('company_name', 'like', '%'.$this->company.'%'))
            ->when($this->setupType, fn ($q) => $q->where('setup_type', $this->setupType))
            ->when($minScore !== null, fn ($q) => $q->where('setup_score', '>=', $minScore))
            ->when($minMcap !== null, fn ($q) => $q->where('market_cap', '>=', $minMcap))
            ->when($this->exchange, fn ($q) => $q->where('exchange', $this->exchange))
            ->when($this->marketCapCategory, fn ($q) => $q->where('market_cap_category', $this->marketCapCategory))
            ->when($this->dateFrom, fn ($q) => $q->whereDate('detected_at', '>=', $this->dateFrom))
            ->when($this->dateTo, fn ($q) => $q->whereDate('detected_at', '<=', $this->dateTo))
            ->when($this->unwatchedOnly && $watchedSymbols->isNotEmpty(),
                fn ($q) => $q->whereNotIn('symbol', $watchedSymbols->all()));

        $scorer = app(StockBuySetupScorer::class);
        $configService = app(BuySetupConfigService::class);

        if ($this->bonusType === 'ignition_accumulation' || $this->bonusType === 'ignition') {
            $setupTypesConfig = $configService->getSetupTypes();
            $query->where(function ($q) use ($setupTypesConfig, $configService) {
                $hasAnyEnabled = false;
                foreach ($setupTypesConfig as $typeKey => $typeData) {
                    if (! ($typeData['enabled'] ?? true)) {
                        continue;
                    }
                    $ignConfig = $configService->getIgnitionBonusConfig($typeKey);
                    if ($ignConfig['bonus_points'] <= 0) {
                        continue;
                    }
                    $hasAnyEnabled = true;
                    $minBaseDays = (int) $ignConfig['min_base_days'];
                    $minDryUpScore = ((float) $ignConfig['min_volume_dry_up_pct']) / 100.0;
                    $priceLedRvol = (float) $ignConfig['price_led_min_relative_volume'];
                    $priceLedPrice = (float) $ignConfig['price_led_min_price_change_pct'];
                    $volLedRvol = (float) $ignConfig['volume_led_min_relative_volume'];
                    $volLedPrice = (float) $ignConfig['volume_led_min_price_change_pct'];
                    $zeroBonusPostGain = (float) $ignConfig['zero_bonus_post_gain_pct'];

                    $q->orWhere(function ($sub) use ($typeKey, $minBaseDays, $minDryUpScore, $priceLedRvol, $priceLedPrice, $volLedRvol, $volLedPrice, $zeroBonusPostGain) {
                        $sub->where('setup_type', $typeKey)
                            ->whereNotNull('base_duration_days')
                            ->where('base_duration_days', '>=', $minBaseDays)
                            ->whereNotNull('volume_dry_up_score')
                            ->where('volume_dry_up_score', '>=', $minDryUpScore)
                            ->whereNotNull('spike_relative_volume')
                            ->whereNotNull('spike_price_change_pct')
                            ->whereNotNull('post_ignition_peak_gain_pct')
                            ->where('post_ignition_peak_gain_pct', '<', $zeroBonusPostGain)
                            ->where(function ($confirm) use ($priceLedRvol, $priceLedPrice, $volLedRvol, $volLedPrice) {
                                $confirm->where(function ($p) use ($priceLedRvol, $priceLedPrice) {
                                    $p->where('spike_relative_volume', '>=', $priceLedRvol)
                                        ->where('spike_price_change_pct', '>=', $priceLedPrice);
                                })->orWhere(function ($v) use ($volLedRvol, $volLedPrice) {
                                    $v->where('spike_relative_volume', '>=', $volLedRvol)
                                        ->where('spike_price_change_pct', '>=', $volLedPrice);
                                });
                            });
                    });
                }
                if (! $hasAnyEnabled) {
                    $q->whereRaw('0 = 1');
                }
            });
        } elseif ($this->bonusType === 'growth_synergy') {
            $setupTypesConfig = $configService->getSetupTypes();
            $query->where(function ($q) use ($setupTypesConfig, $configService, $scorer) {
                $hasAnyEnabled = false;
                foreach ($setupTypesConfig as $typeKey => $typeData) {
                    if (! ($typeData['enabled'] ?? true)) {
                        continue;
                    }
                    $growthConfig = $configService->getGrowthSynergyBonusConfig($typeKey);
                    if (! $growthConfig['enabled'] || $growthConfig['max_points'] <= 0) {
                        continue;
                    }
                    $hasAnyEnabled = true;
                    $minSalesYoy = (float) $growthConfig['min_sales_yoy'];
                    $minSalesAccel = $scorer->minSalesAccelerationForScore((float) $growthConfig['medium_threshold']);
                    $minOpMargin = $scorer->minOperatingMarginExpansionForScore((float) $growthConfig['medium_threshold'], $typeKey);

                    $q->orWhere(function ($sub) use ($typeKey, $minSalesYoy, $minSalesAccel, $minOpMargin) {
                        $sub->where('setup_type', $typeKey)
                            ->whereNotNull('quarterly_revenue_growth_pct')
                            ->where('quarterly_revenue_growth_pct', '>=', $minSalesYoy)
                            ->whereNotNull('sales_acceleration')
                            ->where('sales_acceleration', '>=', $minSalesAccel)
                            ->whereNotNull('operating_margin_expansion_bps')
                            ->where('operating_margin_expansion_bps', '>=', $minOpMargin);
                    });
                }
                if (! $hasAnyEnabled) {
                    $q->whereRaw('0 = 1');
                }
            });
        }

        $sortBy = in_array($this->sortBy, ['symbol', 'company_name', 'setup_score', 'heartbeat_score', 'detected_at', 'spike_date'], true) ? $this->sortBy : 'setup_score';
        $direction = strtolower($this->sortDirection) === 'asc' ? 'asc' : 'desc';

        $alerts = $query
            ->orderBy($sortBy, $direction)
            ->orderByDesc('detected_at')
            ->paginate(25, ['*'], 'page', $this->getPage());

        $scoreBreakdowns = $alerts->getCollection()
            ->mapWithKeys(function (StockBuySetupAlert $alert) use ($scorer) {
                $breakdown = $scorer->breakdown($alert, $alert->setup_type);
                $growthSynergyBonus = $scorer->growthSynergyBonusBreakdownEntry($alert, $alert->setup_type);
                if ($growthSynergyBonus['max'] > 0) {
                    $breakdown['growth_synergy_bonus'] = $growthSynergyBonus;
                }
                $ignitionBonus = $scorer->ignitionBonusBreakdownEntry($alert, $alert->setup_type);
                if ($ignitionBonus['max'] > 0) {
                    $breakdown['ignition_bonus'] = $ignitionBonus;
                }

                return [$alert->id => $breakdown];
            });

        return view('livewire.watchlists.stock-buy-setups', [
            'alerts' => $alerts,
            'watched' => $watchedSymbols,
            'exchanges' => $configService->getExchanges(),
            'setupTypes' => $this->setupTypes(),
            'scoreBreakdowns' => $scoreBreakdowns,
            'scorer' => $scorer,
            'configService' => $configService,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function setupTypes(): array
    {
        $configured = app(BuySetupConfigService::class)->getSetupTypes();

        return collect($configured)
            ->filter(fn (array $type) => (bool) ($type['enabled'] ?? false))
            ->mapWithKeys(fn (array $type, string $key) => [$key => (string) ($type['label'] ?? $key)])
            ->all();
    }
}
