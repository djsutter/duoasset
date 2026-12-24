<?php

namespace App\Services\Stocks;

use App\Models\Setting;
use App\Services\Stocks\Algorithms\BuySetupAlgorithmRegistry;
use Illuminate\Support\Str;

class BuySetupConfigService
{
    public const SETTING_KEY = 'buy_setup_config';

    /**
     * Default Operating Margin Expansion (TTM YoY) threshold interpolation
     * points, expressed in basis points. See ThresholdInterpolationScorer.
     */
    public const DEFAULT_OPERATING_MARGIN_EXPANSION_THRESHOLDS = [
        'threshold_25' => 250,
        'threshold_50' => 500,
        'threshold_75' => 1000,
        'threshold_100' => 1500,
    ];

    /**
     * Default Free Cash Flow Margin Expansion (TTM YoY) threshold
     * interpolation points, expressed in basis points. Mirrors Operating
     * Margin Expansion. See ThresholdInterpolationScorer.
     */
    public const DEFAULT_FCF_MARGIN_EXPANSION_THRESHOLDS = [
        'threshold_25' => 250,
        'threshold_50' => 500,
        'threshold_75' => 1000,
        'threshold_100' => 1500,
    ];

    /**
     * Default Growth Synergy Bonus configuration. Disabled by default so
     * existing setup scores never change unless a user explicitly opts in.
     * See StockBuySetupScorer::growthSynergyBonus().
     */
    public const DEFAULT_GROWTH_SYNERGY_BONUS = [
        'enabled' => false,
        'color' => 'lightgreen',
        'max_points' => 10,
        'min_sales_yoy' => 20,
        'medium_threshold' => 50,
        'strong_threshold' => 75,
        'exceptional_threshold' => 90,
    ];

    /**
     * Default Ignition / Early Accumulation Bonus configuration. Disabled by
     * default (bonus_points = 0) so existing setup scores never change
     * unless a user explicitly opts in.
     * See StockBuySetupScorer::ignitionBonus().
     */
    public const DEFAULT_IGNITION_BONUS = [
        'bonus_points' => 0,
        'color' => 'yellow',

        'min_base_days' => 90,
        'min_volume_dry_up_pct' => 30,

        'price_led_min_relative_volume' => 2.2,
        'price_led_min_price_change_pct' => 12.0,

        'volume_led_min_relative_volume' => 3.0,
        'volume_led_min_price_change_pct' => 8.0,

        'full_bonus_max_post_gain_pct' => 15.0,
        'zero_bonus_post_gain_pct' => 40.0,
    ];

    /**
     * Default per-setup-type market-cap eligibility range, in whole
     * dollars. Applied to existing setup types missing this setting and
     * to newly created setup types.
     */
    public const DEFAULT_MIN_MARKET_CAP = 50000000;

    public const DEFAULT_MAX_MARKET_CAP = 1000000000000;

    /**
     * Default per-setup-type Book Value (P/B ratio) logarithmic scoring
     * configuration keys and defaults.
     */
    public const BOOK_VALUE_WEIGHT = 10;

    public const EXCEPTIONAL_BOOK_VALUE = 1.25;

    public const AMAZING_BOOK_VALUE = 0.90;

    public const DEFAULT_BOOK_VALUE_WEIGHT = self::BOOK_VALUE_WEIGHT;

    public const DEFAULT_EXCEPTIONAL_BOOK_VALUE = self::EXCEPTIONAL_BOOK_VALUE;

    public const DEFAULT_AMAZING_BOOK_VALUE = self::AMAZING_BOOK_VALUE;

    public const DEFAULT_BOOK_VALUE_THRESHOLDS = [
        'EXCEPTIONAL_BOOK_VALUE' => self::EXCEPTIONAL_BOOK_VALUE,
        'AMAZING_BOOK_VALUE' => self::AMAZING_BOOK_VALUE,
    ];

    /**
     * Default configuration matching the initial specification.
     */
    public const DEFAULT_CONFIG = [
        'scanner_enabled' => true,
        'equity_validation_enabled' => true,
        'min_setup_score' => 0,
        'notify_min_setup_score' => 50,
        'min_heartbeat_score' => 50,
        'min_market_cap' => self::DEFAULT_MIN_MARKET_CAP,
        'max_market_cap' => self::DEFAULT_MAX_MARKET_CAP,
        'max_symbols' => 4000,
        'exchanges' => ['NYSE', 'NASDAQ', 'TSX', 'TSXV', 'AMEX', 'OTC'],
        'history_lookback_days' => 504,
        'benchmark_symbols' => ['SPY', 'IWM'],
        'notification_email' => 'j@7pro.ca',
        'setup_types' => [
            'heartbeat_consolidation_spike' => [
                'key' => 'heartbeat_consolidation_spike',
                'label' => 'Heartbeat consolidation + spike',
                'algorithm' => 'heartbeat_consolidation_spike',
                'enabled' => true,
                'recent_spike_window_days' => 60,
                'max_spike_age_days' => 84,
                'min_base_days' => 45,
                'max_base_days' => 120,
                'max_range_compression_pct' => 40.0,
                'max_atr_ratio' => 0.85,
                'sleepy_volume_large_cap_penalty_pct' => 40.0,
                'sleepy_volume_medium_cap_penalty_pct' => 30.0,
                'sleepy_volume_small_cap_penalty_pct' => 20.0,
                'sleepy_volume_micro_cap_penalty_pct' => 15.0,
                'prior_year_revenue_penalties' => [
                    ['threshold' => 100000, 'penalty_pct' => 25],
                ],
                'score_weights' => [
                    'spike_rarity' => ['weight' => 25, 'enabled' => true],
                    'base_duration' => ['weight' => 10, 'enabled' => true],
                    'range_compression' => ['weight' => 15, 'enabled' => true],
                    'atr_contraction' => ['weight' => 10, 'enabled' => true],
                    'volume_dry_up' => ['weight' => 10, 'enabled' => true],
                    'breakout_distance' => ['weight' => 10, 'enabled' => true],
                    'ma_alignment' => ['weight' => 10, 'enabled' => true],
                    'relative_strength' => ['weight' => 10, 'enabled' => true],
                    'earnings_acceleration' => ['weight' => 5, 'enabled' => true],
                    'sales_acceleration' => ['weight' => 5, 'enabled' => true],
                    'operating_margin_expansion' => ['weight' => 10, 'enabled' => true],
                    'fcf_margin_expansion' => ['weight' => 10, 'enabled' => true],
                    'book_value' => ['weight' => self::BOOK_VALUE_WEIGHT, 'enabled' => true],
                ],
                'BOOK_VALUE_WEIGHT' => self::BOOK_VALUE_WEIGHT,
                'EXCEPTIONAL_BOOK_VALUE' => self::EXCEPTIONAL_BOOK_VALUE,
                'AMAZING_BOOK_VALUE' => self::AMAZING_BOOK_VALUE,
                'operating_margin_expansion_thresholds' => self::DEFAULT_OPERATING_MARGIN_EXPANSION_THRESHOLDS,
                'fcf_margin_expansion_thresholds' => self::DEFAULT_FCF_MARGIN_EXPANSION_THRESHOLDS,
                'growth_synergy_bonus' => self::DEFAULT_GROWTH_SYNERGY_BONUS,
                'ignition_bonus' => self::DEFAULT_IGNITION_BONUS,
                'min_market_cap' => self::DEFAULT_MIN_MARKET_CAP,
                'max_market_cap' => self::DEFAULT_MAX_MARKET_CAP,
            ],
            'range_compression_breakout' => [
                'key' => 'range_compression_breakout',
                'label' => 'Range compression breakout',
                'algorithm' => 'range_compression_breakout',
                'enabled' => false,
                'recent_spike_window_days' => 60,
                'max_spike_age_days' => 84,
                'min_base_days' => 45,
                'max_base_days' => 120,
                'max_range_compression_pct' => 40.0,
                'max_atr_ratio' => 0.85,
                'sleepy_volume_large_cap_penalty_pct' => 40.0,
                'sleepy_volume_medium_cap_penalty_pct' => 30.0,
                'sleepy_volume_small_cap_penalty_pct' => 20.0,
                'sleepy_volume_micro_cap_penalty_pct' => 15.0,
                'prior_year_revenue_penalties' => [
                    ['threshold' => 100000, 'penalty_pct' => 25],
                ],
                'score_weights' => [
                    'spike_rarity' => ['weight' => 25, 'enabled' => true],
                    'base_duration' => ['weight' => 10, 'enabled' => true],
                    'range_compression' => ['weight' => 15, 'enabled' => true],
                    'atr_contraction' => ['weight' => 10, 'enabled' => true],
                    'volume_dry_up' => ['weight' => 10, 'enabled' => true],
                    'breakout_distance' => ['weight' => 10, 'enabled' => true],
                    'ma_alignment' => ['weight' => 10, 'enabled' => true],
                    'relative_strength' => ['weight' => 10, 'enabled' => true],
                    'earnings_acceleration' => ['weight' => 5, 'enabled' => true],
                    'sales_acceleration' => ['weight' => 5, 'enabled' => true],
                    'operating_margin_expansion' => ['weight' => 10, 'enabled' => false],
                    'fcf_margin_expansion' => ['weight' => 10, 'enabled' => false],
                    'book_value' => ['weight' => self::BOOK_VALUE_WEIGHT, 'enabled' => true],
                ],
                'BOOK_VALUE_WEIGHT' => self::BOOK_VALUE_WEIGHT,
                'EXCEPTIONAL_BOOK_VALUE' => self::EXCEPTIONAL_BOOK_VALUE,
                'AMAZING_BOOK_VALUE' => self::AMAZING_BOOK_VALUE,
                'operating_margin_expansion_thresholds' => self::DEFAULT_OPERATING_MARGIN_EXPANSION_THRESHOLDS,
                'fcf_margin_expansion_thresholds' => self::DEFAULT_FCF_MARGIN_EXPANSION_THRESHOLDS,
                'growth_synergy_bonus' => self::DEFAULT_GROWTH_SYNERGY_BONUS,
                'ignition_bonus' => self::DEFAULT_IGNITION_BONUS,
                'min_market_cap' => self::DEFAULT_MIN_MARKET_CAP,
                'max_market_cap' => self::DEFAULT_MAX_MARKET_CAP,
            ],
            'floor_reversal_accumulation' => [
                'key' => 'floor_reversal_accumulation',
                'label' => 'Floor reversal / accumulation',
                'algorithm' => 'floor_reversal_accumulation',
                'enabled' => false,
                'recent_spike_window_days' => 60,
                'max_spike_age_days' => 84,
                'min_base_days' => 45,
                'max_base_days' => 120,
                'max_range_compression_pct' => 40.0,
                'max_atr_ratio' => 0.85,
                'sleepy_volume_large_cap_penalty_pct' => 40.0,
                'sleepy_volume_medium_cap_penalty_pct' => 30.0,
                'sleepy_volume_small_cap_penalty_pct' => 20.0,
                'sleepy_volume_micro_cap_penalty_pct' => 15.0,
                'prior_year_revenue_penalties' => [
                    ['threshold' => 100000, 'penalty_pct' => 25],
                ],
                'score_weights' => [
                    'spike_rarity' => ['weight' => 25, 'enabled' => true],
                    'base_duration' => ['weight' => 10, 'enabled' => true],
                    'range_compression' => ['weight' => 15, 'enabled' => true],
                    'atr_contraction' => ['weight' => 10, 'enabled' => true],
                    'volume_dry_up' => ['weight' => 10, 'enabled' => true],
                    'breakout_distance' => ['weight' => 10, 'enabled' => true],
                    'ma_alignment' => ['weight' => 10, 'enabled' => true],
                    'relative_strength' => ['weight' => 10, 'enabled' => true],
                    'earnings_acceleration' => ['weight' => 5, 'enabled' => true],
                    'sales_acceleration' => ['weight' => 5, 'enabled' => true],
                    'operating_margin_expansion' => ['weight' => 10, 'enabled' => false],
                    'fcf_margin_expansion' => ['weight' => 10, 'enabled' => false],
                    'book_value' => ['weight' => self::BOOK_VALUE_WEIGHT, 'enabled' => true],
                ],
                'BOOK_VALUE_WEIGHT' => self::BOOK_VALUE_WEIGHT,
                'EXCEPTIONAL_BOOK_VALUE' => self::EXCEPTIONAL_BOOK_VALUE,
                'AMAZING_BOOK_VALUE' => self::AMAZING_BOOK_VALUE,
                'operating_margin_expansion_thresholds' => self::DEFAULT_OPERATING_MARGIN_EXPANSION_THRESHOLDS,
                'fcf_margin_expansion_thresholds' => self::DEFAULT_FCF_MARGIN_EXPANSION_THRESHOLDS,
                'growth_synergy_bonus' => self::DEFAULT_GROWTH_SYNERGY_BONUS,
                'ignition_bonus' => self::DEFAULT_IGNITION_BONUS,
                'min_market_cap' => self::DEFAULT_MIN_MARKET_CAP,
                'max_market_cap' => self::DEFAULT_MAX_MARKET_CAP,
            ],
            'early_breakout_followthrough' => [
                'key' => 'early_breakout_followthrough',
                'label' => 'Early breakout follow-through',
                'algorithm' => 'early_breakout_followthrough',
                'enabled' => false,
                'recent_spike_window_days' => 60,
                'max_spike_age_days' => 84,
                'min_base_days' => 45,
                'max_base_days' => 120,
                'max_range_compression_pct' => 40.0,
                'max_atr_ratio' => 0.85,
                'sleepy_volume_large_cap_penalty_pct' => 40.0,
                'sleepy_volume_medium_cap_penalty_pct' => 30.0,
                'sleepy_volume_small_cap_penalty_pct' => 20.0,
                'sleepy_volume_micro_cap_penalty_pct' => 15.0,
                'prior_year_revenue_penalties' => [
                    ['threshold' => 100000, 'penalty_pct' => 25],
                ],
                'score_weights' => [
                    'spike_rarity' => ['weight' => 25, 'enabled' => true],
                    'base_duration' => ['weight' => 10, 'enabled' => true],
                    'range_compression' => ['weight' => 15, 'enabled' => true],
                    'atr_contraction' => ['weight' => 10, 'enabled' => true],
                    'volume_dry_up' => ['weight' => 10, 'enabled' => true],
                    'breakout_distance' => ['weight' => 10, 'enabled' => true],
                    'ma_alignment' => ['weight' => 10, 'enabled' => true],
                    'relative_strength' => ['weight' => 10, 'enabled' => true],
                    'earnings_acceleration' => ['weight' => 5, 'enabled' => true],
                    'sales_acceleration' => ['weight' => 5, 'enabled' => true],
                    'operating_margin_expansion' => ['weight' => 10, 'enabled' => false],
                    'fcf_margin_expansion' => ['weight' => 10, 'enabled' => false],
                    'book_value' => ['weight' => self::BOOK_VALUE_WEIGHT, 'enabled' => true],
                ],
                'BOOK_VALUE_WEIGHT' => self::BOOK_VALUE_WEIGHT,
                'EXCEPTIONAL_BOOK_VALUE' => self::EXCEPTIONAL_BOOK_VALUE,
                'AMAZING_BOOK_VALUE' => self::AMAZING_BOOK_VALUE,
                'operating_margin_expansion_thresholds' => self::DEFAULT_OPERATING_MARGIN_EXPANSION_THRESHOLDS,
                'fcf_margin_expansion_thresholds' => self::DEFAULT_FCF_MARGIN_EXPANSION_THRESHOLDS,
                'growth_synergy_bonus' => self::DEFAULT_GROWTH_SYNERGY_BONUS,
                'ignition_bonus' => self::DEFAULT_IGNITION_BONUS,
                'min_market_cap' => self::DEFAULT_MIN_MARKET_CAP,
                'max_market_cap' => self::DEFAULT_MAX_MARKET_CAP,
            ],
        ],
    ];

    /**
     * Get the full configuration array.
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        try {
            $setting = Setting::query()->where('key', self::SETTING_KEY)->first();
            if ($setting && ! empty($setting->value)) {
                $saved = json_decode($setting->value, true);
                if (is_array($saved)) {
                    return $this->mergeWithDefaults($saved);
                }
            }
        } catch (\Throwable) {
            // Fall back to defaults if DB is unavailable during migrations or tests
        }

        return $this->mergeWithDefaults([]);
    }

    /**
     * Save configuration array to settings table and runtime config.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function saveConfig(array $config): array
    {
        $normalized = $this->sanitizeConfig($config);

        Setting::updateOrCreate(
            ['key' => self::SETTING_KEY],
            ['value' => json_encode($normalized)]
        );

        $this->syncToRuntimeConfig($normalized);

        return $normalized;
    }

    /**
     * Reset configuration to default template.
     *
     * @return array<string, mixed>
     */
    public function resetToDefaults(): array
    {
        Setting::query()->where('key', self::SETTING_KEY)->delete();
        $defaults = self::DEFAULT_CONFIG;
        $this->syncToRuntimeConfig($defaults);

        return $defaults;
    }

    public function isScannerEnabled(): bool
    {
        return (bool) ($this->getConfig()['scanner_enabled'] ?? true);
    }

    public function isEquityValidationEnabled(): bool
    {
        return (bool) ($this->getConfig()['equity_validation_enabled'] ?? config('market_data.buy_setup_scanner.equity_validation_enabled', true));
    }

    public function getMinSetupScore(): int
    {
        return (int) ($this->getConfig()['min_setup_score'] ?? 0);
    }

    public function getNotifyMinSetupScore(): int
    {
        return (int) ($this->getConfig()['notify_min_setup_score'] ?? 50);
    }

    public function getMinHeartbeatScore(): int
    {
        return (int) ($this->getConfig()['min_heartbeat_score'] ?? 50);
    }

    public function getMinMarketCap(): int
    {
        return (int) ($this->getConfig()['min_market_cap'] ?? self::DEFAULT_MIN_MARKET_CAP);
    }

    public function getMaxMarketCap(): int
    {
        return (int) ($this->getConfig()['max_market_cap'] ?? self::DEFAULT_MAX_MARKET_CAP);
    }

    /**
     * Market-cap eligibility range for the given setup type, in whole
     * dollars. Falls back to the global scanner defaults (config/env)
     * when a setup type predates this setting.
     *
     * @return array{min: int, max: int}
     */
    public function getSetupMarketCapRange(?string $setupType = null): array
    {
        $type = $this->getSetupType($setupType);

        $min = isset($type['min_market_cap']) && is_numeric($type['min_market_cap'])
            ? (int) $type['min_market_cap']
            : $this->getMinMarketCap();
        $max = isset($type['max_market_cap']) && is_numeric($type['max_market_cap'])
            ? (int) $type['max_market_cap']
            : $this->getMaxMarketCap();

        if ($min < 0 || $max <= 0 || $min > $max) {
            return [
                'min' => $this->getMinMarketCap(),
                'max' => $this->getMaxMarketCap(),
            ];
        }

        return ['min' => $min, 'max' => $max];
    }

    /**
     * Widened market-cap range spanning every enabled setup type: the
     * lowest configured minimum and the highest configured maximum.
     *
     * Intended for the scanner's upstream FMP company-screener query so
     * candidate stocks are never excluded before per-setup eligibility
     * (min_market_cap / max_market_cap) is evaluated for each setup type.
     *
     * @return array{min: int, max: int}
     */
    public function getEnabledSetupTypesMarketCapRange(): array
    {
        $min = null;
        $max = null;

        foreach ($this->getSetupTypes() as $key => $type) {
            if (! (bool) ($type['enabled'] ?? false)) {
                continue;
            }

            $range = $this->getSetupMarketCapRange($key);
            $min = $min === null ? $range['min'] : min($min, $range['min']);
            $max = $max === null ? $range['max'] : max($max, $range['max']);
        }

        return [
            'min' => $min ?? $this->getMinMarketCap(),
            'max' => $max ?? $this->getMaxMarketCap(),
        ];
    }

    public function getMaxSymbols(): int
    {
        return (int) ($this->getConfig()['max_symbols'] ?? 4000);
    }

    /**
     * @return array<int, string>
     */
    public function getExchanges(): array
    {
        $exchanges = $this->getConfig()['exchanges'] ?? ['NYSE', 'NASDAQ', 'TSX', 'TSXV', 'AMEX', 'OTC'];
        if (is_string($exchanges)) {
            $exchanges = explode(',', $exchanges);
        }

        return array_values(array_filter(array_map('trim', (array) $exchanges)));
    }

    public function getHistoryLookbackDays(): int
    {
        return (int) ($this->getConfig()['history_lookback_days'] ?? 504);
    }

    /**
     * @return array<int, string>
     */
    public function getBenchmarkSymbols(): array
    {
        $benchmarks = $this->getConfig()['benchmark_symbols'] ?? ['SPY', 'IWM'];
        if (is_string($benchmarks)) {
            $benchmarks = explode(',', $benchmarks);
        }

        return array_values(array_filter(array_map('trim', (array) $benchmarks)));
    }

    public function getNotificationEmail(): ?string
    {
        $email = $this->getConfig()['notification_email'] ?? null;

        return ! empty($email) ? trim((string) $email) : null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getSetupTypes(): array
    {
        return (array) ($this->getConfig()['setup_types'] ?? []);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSetupType(?string $key): ?array
    {
        if ($key === null) {
            $key = 'heartbeat_consolidation_spike';
        }

        $types = $this->getSetupTypes();

        return $types[$key] ?? ($types['heartbeat_consolidation_spike'] ?? null);
    }

    /**
     * Effective detection algorithm key for the given setup type (see
     * BuySetupAlgorithmRegistry). Falls back to the setup type's own key
     * when no `algorithm` is configured, and to the registry's default
     * (Heartbeat Consolidation + Spike) when that key isn't a known
     * algorithm — so older saved configs behave exactly as before.
     */
    public function getSetupAlgorithm(?string $setupType = null): string
    {
        $type = $this->getSetupType($setupType);
        $key = (string) ($type['algorithm'] ?? $type['key'] ?? BuySetupAlgorithmRegistry::DEFAULT_KEY);

        return BuySetupAlgorithmRegistry::has($key) ? $key : BuySetupAlgorithmRegistry::DEFAULT_KEY;
    }

    /**
     * Returns effective component weights (0 for disabled components).
     *
     * @return array<string, int>
     */
    public function getScoreWeights(?string $setupType = null): array
    {
        $meta = $this->getScoreWeightsMeta($setupType);

        $weights = [];
        foreach ($meta as $key => $data) {
            $enabled = (bool) ($data['enabled'] ?? true);
            $weight = (int) ($data['weight'] ?? 0);
            $weights[$key] = $enabled ? max(0, $weight) : 0;
        }

        return $weights;
    }

    /**
     * Returns component weights with their enabled status.
     *
     * @return array<string, array{weight: int, enabled: bool}>
     */
    public function getScoreWeightsMeta(?string $setupType = null): array
    {
        $type = $this->getSetupType($setupType);
        $defaultWeights = self::DEFAULT_CONFIG['setup_types']['heartbeat_consolidation_spike']['score_weights'];
        $defaultWeights['management_quality'] = ['weight' => 20, 'enabled' => false];

        if (! isset($type['score_weights']) || ! is_array($type['score_weights'])) {
            return $defaultWeights;
        }

        $weights = [];
        foreach ($defaultWeights as $key => $default) {
            if (isset($type['score_weights'][$key])) {
                $item = $type['score_weights'][$key];
                if (is_array($item)) {
                    $weights[$key] = [
                        'weight' => max(0, (int) ($item['weight'] ?? $default['weight'])),
                        'enabled' => (bool) ($item['enabled'] ?? true),
                    ];
                } else {
                    $weights[$key] = [
                        'weight' => max(0, (int) $item),
                        'enabled' => true,
                    ];
                }
            } else {
                $weights[$key] = $default;
            }
        }

        foreach ($type['score_weights'] as $key => $item) {
            if (! isset($weights[$key])) {
                if (is_array($item)) {
                    $weights[$key] = [
                        'weight' => max(0, (int) ($item['weight'] ?? 0)),
                        'enabled' => (bool) ($item['enabled'] ?? true),
                    ];
                } else {
                    $weights[$key] = [
                        'weight' => max(0, (int) $item),
                        'enabled' => true,
                    ];
                }
            }
        }

        if (isset($type['BOOK_VALUE_WEIGHT']) && is_numeric($type['BOOK_VALUE_WEIGHT'])) {
            $bvWeight = max(0, (int) $type['BOOK_VALUE_WEIGHT']);
            if (! isset($type['score_weights']['book_value'])) {
                $weights['book_value']['weight'] = $bvWeight;
            }
        }

        return $weights;
    }

    /**
     * Get the Book Value scoring configuration for a setup type.
     *
     * @return array{
     *     enabled: bool,
     *     weight: int,
     *     BOOK_VALUE_WEIGHT: int,
     *     EXCEPTIONAL_BOOK_VALUE: float,
     *     AMAZING_BOOK_VALUE: float,
     *     exceptional_book_value: float,
     *     amazing_book_value: float
     * }
     */
    public function getBookValueConfig(?string $setupType = null): array
    {
        $type = $this->getSetupType($setupType);
        $weightsMeta = $this->getScoreWeightsMeta($setupType);
        $bvMeta = $weightsMeta['book_value'] ?? ['weight' => self::BOOK_VALUE_WEIGHT, 'enabled' => true];

        $weight = (int) ($bvMeta['weight'] ?? self::BOOK_VALUE_WEIGHT);
        $enabled = (bool) ($bvMeta['enabled'] ?? true);

        $exceptional = isset($type['EXCEPTIONAL_BOOK_VALUE']) && is_numeric($type['EXCEPTIONAL_BOOK_VALUE'])
            ? (float) $type['EXCEPTIONAL_BOOK_VALUE']
            : self::EXCEPTIONAL_BOOK_VALUE;
        $amazing = isset($type['AMAZING_BOOK_VALUE']) && is_numeric($type['AMAZING_BOOK_VALUE'])
            ? (float) $type['AMAZING_BOOK_VALUE']
            : self::AMAZING_BOOK_VALUE;

        if (! is_finite($amazing) || ! is_finite($exceptional) || $amazing <= 0 || $amazing >= $exceptional) {
            $exceptional = self::EXCEPTIONAL_BOOK_VALUE;
            $amazing = self::AMAZING_BOOK_VALUE;
        }

        return [
            'enabled' => $enabled,
            'weight' => max(0, $weight),
            'BOOK_VALUE_WEIGHT' => max(0, $weight),
            'EXCEPTIONAL_BOOK_VALUE' => $exceptional,
            'AMAZING_BOOK_VALUE' => $amazing,
            'exceptional_book_value' => $exceptional,
            'amazing_book_value' => $amazing,
        ];
    }

    public function getMinimumManagementScore(?string $setupType = null): int
    {
        $type = $this->getSetupType($setupType);
        $minimum = $type['minimum_management_score'] ?? 0;

        return is_numeric($minimum) ? max(0, min(100, (int) $minimum)) : 0;
    }

    /**
     * Get the Book Value P/B ratio anchor thresholds for a setup type.
     *
     * @return array{EXCEPTIONAL_BOOK_VALUE: float, AMAZING_BOOK_VALUE: float}
     */
    public function getBookValueThresholds(?string $setupType = null): array
    {
        $config = $this->getBookValueConfig($setupType);

        return [
            'EXCEPTIONAL_BOOK_VALUE' => $config['EXCEPTIONAL_BOOK_VALUE'],
            'AMAZING_BOOK_VALUE' => $config['AMAZING_BOOK_VALUE'],
        ];
    }

    /**
     * Idempotently ensure any persisted buy_setup_config in the database
     * includes the Book Value configuration keys across all setup types
     * while preserving existing configuration values and component weights.
     *
     * @return array<string, mixed>
     */
    public function ensureBookValueConfigMigrated(): array
    {
        try {
            $setting = Setting::query()->where('key', self::SETTING_KEY)->first();
            if (! $setting || empty($setting->value)) {
                return $this->getConfig();
            }

            $saved = json_decode($setting->value, true);
            if (! is_array($saved)) {
                return $this->getConfig();
            }

            $merged = $this->mergeWithDefaults($saved);
            Setting::updateOrCreate(
                ['key' => self::SETTING_KEY],
                ['value' => json_encode($merged)]
            );
            $this->syncToRuntimeConfig($merged);

            return $merged;
        } catch (\Throwable) {
            return $this->getConfig();
        }
    }

    /**
     * @return array<string, float|int>
     */
    public function getSleepyVolumePenalties(?string $setupType = null): array
    {
        $type = $this->getSetupType($setupType);

        return [
            'large' => (float) ($type['sleepy_volume_large_cap_penalty_pct'] ?? 40),
            'medium' => (float) ($type['sleepy_volume_medium_cap_penalty_pct'] ?? 30),
            'small' => (float) ($type['sleepy_volume_small_cap_penalty_pct'] ?? 20),
            'micro' => (float) ($type['sleepy_volume_micro_cap_penalty_pct'] ?? 15),
        ];
    }

    /**
     * @return array<int, array{threshold: float|int, penalty_pct: float|int}>
     */
    public function getPriorYearRevenuePenalties(?string $setupType = null): array
    {
        $type = $this->getSetupType($setupType);
        $defaultPenalties = self::DEFAULT_CONFIG['setup_types']['heartbeat_consolidation_spike']['prior_year_revenue_penalties'];

        $penalties = $type['prior_year_revenue_penalties'] ?? $defaultPenalties;

        if (! is_array($penalties)) {
            return [];
        }

        // Sort ascending by threshold
        usort($penalties, fn ($a, $b) => ((float) ($a['threshold'] ?? 0)) <=> ((float) ($b['threshold'] ?? 0)));

        return array_values($penalties);
    }

    /**
     * Operating Margin Expansion (TTM YoY) score interpolation thresholds,
     * in basis points, for the given setup type.
     *
     * @return array{threshold_25: int, threshold_50: int, threshold_75: int, threshold_100: int}
     */
    public function getOperatingMarginExpansionThresholds(?string $setupType = null): array
    {
        $type = $this->getSetupType($setupType);
        $default = self::DEFAULT_OPERATING_MARGIN_EXPANSION_THRESHOLDS;
        $thresholds = $type['operating_margin_expansion_thresholds'] ?? $default;

        if (! is_array($thresholds)) {
            return $default;
        }

        return [
            'threshold_25' => (int) ($thresholds['threshold_25'] ?? $default['threshold_25']),
            'threshold_50' => (int) ($thresholds['threshold_50'] ?? $default['threshold_50']),
            'threshold_75' => (int) ($thresholds['threshold_75'] ?? $default['threshold_75']),
            'threshold_100' => (int) ($thresholds['threshold_100'] ?? $default['threshold_100']),
        ];
    }

    /**
     * Free Cash Flow Margin Expansion (TTM YoY) score interpolation
     * thresholds, in basis points, for the given setup type.
     *
     * @return array{threshold_25: int, threshold_50: int, threshold_75: int, threshold_100: int}
     */
    public function getFcfMarginExpansionThresholds(?string $setupType = null): array
    {
        $type = $this->getSetupType($setupType);
        $default = self::DEFAULT_FCF_MARGIN_EXPANSION_THRESHOLDS;
        $thresholds = $type['fcf_margin_expansion_thresholds'] ?? $default;

        if (! is_array($thresholds)) {
            return $default;
        }

        return [
            'threshold_25' => (int) ($thresholds['threshold_25'] ?? $default['threshold_25']),
            'threshold_50' => (int) ($thresholds['threshold_50'] ?? $default['threshold_50']),
            'threshold_75' => (int) ($thresholds['threshold_75'] ?? $default['threshold_75']),
            'threshold_100' => (int) ($thresholds['threshold_100'] ?? $default['threshold_100']),
        ];
    }

    /**
     * Growth Synergy Bonus configuration for the given setup type.
     *
     * @return array{enabled: bool, color: string, max_points: int, min_sales_yoy: float, medium_threshold: float, strong_threshold: float, exceptional_threshold: float}
     */
    public function getGrowthSynergyBonusConfig(?string $setupType = null): array
    {
        $type = $this->getSetupType($setupType);
        $default = self::DEFAULT_GROWTH_SYNERGY_BONUS;
        $bonus = $type['growth_synergy_bonus'] ?? $default;

        if (! is_array($bonus)) {
            return $default;
        }

        $color = isset($bonus['color']) && is_string($bonus['color']) && trim($bonus['color']) !== ''
            ? trim($bonus['color'])
            : ($default['color'] ?? 'lightgreen');

        return [
            'enabled' => (bool) ($bonus['enabled'] ?? $default['enabled']),
            'color' => $color,
            'max_points' => (int) ($bonus['max_points'] ?? $default['max_points']),
            'min_sales_yoy' => (float) ($bonus['min_sales_yoy'] ?? $default['min_sales_yoy']),
            'medium_threshold' => (float) ($bonus['medium_threshold'] ?? $default['medium_threshold']),
            'strong_threshold' => (float) ($bonus['strong_threshold'] ?? $default['strong_threshold']),
            'exceptional_threshold' => (float) ($bonus['exceptional_threshold'] ?? $default['exceptional_threshold']),
        ];
    }

    /**
     * Get Ignition / Early Accumulation Bonus configuration for a setup type.
     *
     * @return array{
     *     bonus_points: int,
     *     color: string,
     *     min_base_days: int,
     *     min_volume_dry_up_pct: float,
     *     price_led_min_relative_volume: float,
     *     price_led_min_price_change_pct: float,
     *     volume_led_min_relative_volume: float,
     *     volume_led_min_price_change_pct: float,
     *     full_bonus_max_post_gain_pct: float,
     *     zero_bonus_post_gain_pct: float
     * }
     */
    public function getIgnitionBonusConfig(?string $setupType = null): array
    {
        $type = $this->getSetupType($setupType);
        $default = self::DEFAULT_IGNITION_BONUS;
        $bonus = $type['ignition_bonus'] ?? $default;

        if (! is_array($bonus)) {
            return $default;
        }

        $color = isset($bonus['color']) && is_string($bonus['color']) && trim($bonus['color']) !== ''
            ? trim($bonus['color'])
            : ($default['color'] ?? 'yellow');

        return [
            'bonus_points' => (int) ($bonus['bonus_points'] ?? $default['bonus_points']),
            'color' => $color,
            'min_base_days' => (int) ($bonus['min_base_days'] ?? $default['min_base_days']),
            'min_volume_dry_up_pct' => (float) ($bonus['min_volume_dry_up_pct'] ?? $default['min_volume_dry_up_pct']),
            'price_led_min_relative_volume' => (float) ($bonus['price_led_min_relative_volume'] ?? $default['price_led_min_relative_volume']),
            'price_led_min_price_change_pct' => (float) ($bonus['price_led_min_price_change_pct'] ?? $default['price_led_min_price_change_pct']),
            'volume_led_min_relative_volume' => (float) ($bonus['volume_led_min_relative_volume'] ?? $default['volume_led_min_relative_volume']),
            'volume_led_min_price_change_pct' => (float) ($bonus['volume_led_min_price_change_pct'] ?? $default['volume_led_min_price_change_pct']),
            'full_bonus_max_post_gain_pct' => (float) ($bonus['full_bonus_max_post_gain_pct'] ?? $default['full_bonus_max_post_gain_pct']),
            'zero_bonus_post_gain_pct' => (float) ($bonus['zero_bonus_post_gain_pct'] ?? $default['zero_bonus_post_gain_pct']),
        ];
    }

    /**
     * Whether quarterly cash flow statements are needed by *any* configured
     * setup type, i.e. whether FCF Margin Expansion or the Growth Synergy
     * Bonus (which reuses the FCF Margin Expansion score) is enabled
     * anywhere.
     *
     * Fetching cash flow statements is an extra FMP call per symbol, and
     * the setup type that will ultimately match a given symbol is not
     * known until after fundamentals are loaded (setup detection runs
     * afterwards), so this checks across all setup types rather than a
     * single one. Callers can use this to skip the fetch entirely when
     * neither consumer is enabled for any setup type, avoiding wasted API
     * calls. See EvaluateStockBuySetup::loadFundamentalMetrics().
     */
    public function isCashFlowDataNeeded(): bool
    {
        foreach (array_keys($this->getSetupTypes()) as $key) {
            $weights = $this->getScoreWeightsMeta($key);
            if ((bool) ($weights['fcf_margin_expansion']['enabled'] ?? false)) {
                return true;
            }

            if ($this->getGrowthSynergyBonusConfig($key)['enabled']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Default technical thresholds for a setup type.
     *
     * @return array<string, mixed>
     */
    public function createDefaultSetupType(string $key, string $label): array
    {
        $defaultType = self::DEFAULT_CONFIG['setup_types']['heartbeat_consolidation_spike'];

        return [
            'key' => Str::slug($key, '_'),
            'label' => $label,
            'algorithm' => $defaultType['algorithm'] ?? BuySetupAlgorithmRegistry::DEFAULT_KEY,
            'enabled' => true,
            'recent_spike_window_days' => $defaultType['recent_spike_window_days'],
            'max_spike_age_days' => $defaultType['max_spike_age_days'],
            'min_base_days' => $defaultType['min_base_days'],
            'max_base_days' => $defaultType['max_base_days'],
            'max_range_compression_pct' => $defaultType['max_range_compression_pct'],
            'max_atr_ratio' => $defaultType['max_atr_ratio'],
            'sleepy_volume_large_cap_penalty_pct' => $defaultType['sleepy_volume_large_cap_penalty_pct'],
            'sleepy_volume_medium_cap_penalty_pct' => $defaultType['sleepy_volume_medium_cap_penalty_pct'],
            'sleepy_volume_small_cap_penalty_pct' => $defaultType['sleepy_volume_small_cap_penalty_pct'],
            'sleepy_volume_micro_cap_penalty_pct' => $defaultType['sleepy_volume_micro_cap_penalty_pct'],
            'prior_year_revenue_penalties' => $defaultType['prior_year_revenue_penalties'],
            'score_weights' => $defaultType['score_weights'] + [
                'management_quality' => ['weight' => 20, 'enabled' => false],
            ],
            'minimum_management_score' => 0,
            'BOOK_VALUE_WEIGHT' => $defaultType['BOOK_VALUE_WEIGHT'],
            'EXCEPTIONAL_BOOK_VALUE' => $defaultType['EXCEPTIONAL_BOOK_VALUE'],
            'AMAZING_BOOK_VALUE' => $defaultType['AMAZING_BOOK_VALUE'],
            'operating_margin_expansion_thresholds' => $defaultType['operating_margin_expansion_thresholds'],
            'fcf_margin_expansion_thresholds' => $defaultType['fcf_margin_expansion_thresholds'],
            'growth_synergy_bonus' => $defaultType['growth_synergy_bonus'],
            'ignition_bonus' => $defaultType['ignition_bonus'],
            'min_market_cap' => $defaultType['min_market_cap'],
            'max_market_cap' => $defaultType['max_market_cap'],
        ];
    }

    /**
     * Merge saved config with defaults and env configurations.
     *
     * @param  array<string, mixed>  $saved
     * @return array<string, mixed>
     */
    private function mergeWithDefaults(array $saved): array
    {
        $defaults = self::DEFAULT_CONFIG;
        $isConfigBound = function_exists('config')
            && \Illuminate\Container\Container::getInstance()
            && \Illuminate\Container\Container::getInstance()->bound('config');

        $cfg = fn (string $key, mixed $default) => $isConfigBound ? config($key, $default) : $default;

        // Fallback to config/env if saved has missing global fields
        $config = [
            'scanner_enabled' => (bool) ($saved['scanner_enabled'] ?? $cfg('market_data.buy_setup_scanner.enabled', $defaults['scanner_enabled'])),
            'equity_validation_enabled' => (bool) (array_key_exists('equity_validation_enabled', $saved)
                ? $saved['equity_validation_enabled']
                : $cfg('market_data.buy_setup_scanner.equity_validation_enabled', $defaults['equity_validation_enabled'])),
            'min_setup_score' => (int) ($saved['min_setup_score'] ?? $cfg('market_data.buy_setup_scanner.min_setup_score', $defaults['min_setup_score'])),
            'notify_min_setup_score' => (int) ($saved['notify_min_setup_score'] ?? $cfg('market_data.buy_setup_scanner.notify_min_setup_score', $defaults['notify_min_setup_score'])),
            'min_heartbeat_score' => (int) ($saved['min_heartbeat_score'] ?? $cfg('market_data.buy_setup_scanner.min_heartbeat_score', $defaults['min_heartbeat_score'])),
            'min_market_cap' => (int) ($saved['min_market_cap'] ?? $cfg('market_data.buy_setup_scanner.min_market_cap', $defaults['min_market_cap'])),
            'max_market_cap' => (int) ($saved['max_market_cap'] ?? $cfg('market_data.buy_setup_scanner.max_market_cap', $defaults['max_market_cap'])),
            'max_symbols' => (int) ($saved['max_symbols'] ?? $cfg('market_data.buy_setup_scanner.max_symbols_per_run', $defaults['max_symbols'])),
            'exchanges' => ! empty($saved['exchanges']) ? (array) $saved['exchanges'] : (array) $cfg('market_data.buy_setup_scanner.exchanges', $defaults['exchanges']),
            'history_lookback_days' => (int) ($saved['history_lookback_days'] ?? $cfg('market_data.buy_setup_scanner.history_lookback_days', $defaults['history_lookback_days'])),
            'benchmark_symbols' => ! empty($saved['benchmark_symbols']) ? (array) $saved['benchmark_symbols'] : (array) $cfg('market_data.buy_setup_scanner.benchmark_symbols', $defaults['benchmark_symbols']),
            'notification_email' => $saved['notification_email'] ?? $cfg('market_data.buy_setup_scanner.notification_email', $defaults['notification_email']),
            'setup_types' => [],
        ];

        // Format exchanges and benchmark_symbols as arrays
        if (is_string($config['exchanges'])) {
            $config['exchanges'] = array_values(array_filter(array_map('trim', explode(',', $config['exchanges']))));
        }
        if (is_string($config['benchmark_symbols'])) {
            $config['benchmark_symbols'] = array_values(array_filter(array_map('trim', explode(',', $config['benchmark_symbols']))));
        }

        $savedTypes = (array) ($saved['setup_types'] ?? []);
        $defaultTypes = $defaults['setup_types'];

        if (! empty($savedTypes)) {
            foreach ($savedTypes as $key => $savedType) {
                if (is_array($savedType)) {
                    $defaultType = $defaultTypes[$key] ?? $defaultTypes['heartbeat_consolidation_spike'];
                    $config['setup_types'][$key] = $this->mergeSetupType(
                        $key,
                        $savedType,
                        $defaultType,
                        (int) $config['min_market_cap'],
                        (int) $config['max_market_cap'],
                    );
                }
            }
            // Ensure heartbeat_consolidation_spike always exists
            if (! isset($config['setup_types']['heartbeat_consolidation_spike'])) {
                $config['setup_types']['heartbeat_consolidation_spike'] = $defaultTypes['heartbeat_consolidation_spike'];
            }
        } else {
            foreach ($defaultTypes as $key => $defaultType) {
                $config['setup_types'][$key] = $defaultType;
            }
        }

        foreach ($config['setup_types'] as &$setupType) {
            $setupType['score_weights']['management_quality'] ??= ['weight' => 20, 'enabled' => false];
            $setupType['minimum_management_score'] = is_numeric($setupType['minimum_management_score'] ?? null)
                ? max(0, min(100, (int) $setupType['minimum_management_score']))
                : 0;
        }
        unset($setupType);

        return $config;
    }

    /**
     * @param  array<string, mixed>  $saved
     * @param  array<string, mixed>  $default
     * @return array<string, mixed>
     */
    private function mergeSetupType(string $key, array $saved, array $default, int $globalMinMcap = self::DEFAULT_MIN_MARKET_CAP, int $globalMaxMcap = self::DEFAULT_MAX_MARKET_CAP): array
    {
        $weights = [];
        $savedWeights = (array) ($saved['score_weights'] ?? []);
        foreach ($default['score_weights'] as $wKey => $wDefault) {
            if (isset($savedWeights[$wKey])) {
                $val = $savedWeights[$wKey];
                $weights[$wKey] = [
                    'weight' => max(0, (int) (is_array($val) ? ($val['weight'] ?? $wDefault['weight']) : $val)),
                    'enabled' => is_array($val) ? (bool) ($val['enabled'] ?? true) : true,
                ];
            } else {
                $weights[$wKey] = $wDefault;
            }
        }

        foreach ($savedWeights as $wKey => $val) {
            if (! isset($weights[$wKey])) {
                $weights[$wKey] = [
                    'weight' => max(0, (int) (is_array($val) ? ($val['weight'] ?? 0) : $val)),
                    'enabled' => is_array($val) ? (bool) ($val['enabled'] ?? true) : true,
                ];
            }
        }

        $bookValueConfig = $this->mergeBookValueConfig($key, $saved, $default, $weights['book_value'] ?? ['weight' => self::BOOK_VALUE_WEIGHT, 'enabled' => true]);
        $weights['book_value'] = [
            'weight' => $bookValueConfig['BOOK_VALUE_WEIGHT'],
            'enabled' => $bookValueConfig['enabled'],
        ];
        $managementWeight = $savedWeights['management_quality'] ?? ['weight' => 20, 'enabled' => false];
        $weights['management_quality'] = [
            'weight' => max(0, min(100, (int) (is_array($managementWeight) ? ($managementWeight['weight'] ?? 20) : $managementWeight))),
            'enabled' => is_array($managementWeight) ? (bool) ($managementWeight['enabled'] ?? false) : true,
        ];

        $penalties = [];
        if (isset($saved['prior_year_revenue_penalties']) && is_array($saved['prior_year_revenue_penalties'])) {
            foreach (array_slice($saved['prior_year_revenue_penalties'], 0, 10) as $item) {
                if (is_array($item)) {
                    $threshold = isset($item['threshold']) && is_numeric($item['threshold'])
                        ? max(0, (float) $item['threshold'])
                        : null;
                    $penaltyPct = isset($item['penalty_pct']) && is_numeric($item['penalty_pct'])
                        ? min(100, max(0, (float) $item['penalty_pct']))
                        : null;

                    if ($threshold !== null && $penaltyPct !== null) {
                        $penalties[] = [
                            'threshold' => $threshold,
                            'penalty_pct' => $penaltyPct,
                        ];
                    }
                }
            }
            usort($penalties, fn ($a, $b) => ((float) $a['threshold']) <=> ((float) $b['threshold']));
        } elseif (! isset($saved['prior_year_revenue_penalties'])) {
            $penalties = (array) ($default['prior_year_revenue_penalties'] ?? []);
        }

        return [
            'key' => $key,
            'label' => (string) ($saved['label'] ?? $default['label'] ?? $key),
            'algorithm' => $this->resolveAlgorithmKey($saved['algorithm'] ?? null, $default['algorithm'] ?? $key),
            'enabled' => (bool) ($saved['enabled'] ?? $default['enabled'] ?? false),
            'recent_spike_window_days' => (int) ($saved['recent_spike_window_days'] ?? $default['recent_spike_window_days']),
            'max_spike_age_days' => (int) ($saved['max_spike_age_days'] ?? $default['max_spike_age_days']),
            'min_base_days' => (int) ($saved['min_base_days'] ?? $default['min_base_days']),
            'max_base_days' => (int) ($saved['max_base_days'] ?? $default['max_base_days']),
            'max_range_compression_pct' => (float) ($saved['max_range_compression_pct'] ?? $default['max_range_compression_pct']),
            'max_atr_ratio' => (float) ($saved['max_atr_ratio'] ?? $default['max_atr_ratio']),
            'sleepy_volume_large_cap_penalty_pct' => (float) ($saved['sleepy_volume_large_cap_penalty_pct'] ?? $default['sleepy_volume_large_cap_penalty_pct']),
            'sleepy_volume_medium_cap_penalty_pct' => (float) ($saved['sleepy_volume_medium_cap_penalty_pct'] ?? $default['sleepy_volume_medium_cap_penalty_pct']),
            'sleepy_volume_small_cap_penalty_pct' => (float) ($saved['sleepy_volume_small_cap_penalty_pct'] ?? $default['sleepy_volume_small_cap_penalty_pct']),
            'sleepy_volume_micro_cap_penalty_pct' => (float) ($saved['sleepy_volume_micro_cap_penalty_pct'] ?? $default['sleepy_volume_micro_cap_penalty_pct']),
            'prior_year_revenue_penalties' => $penalties,
            'score_weights' => $weights,
            'minimum_management_score' => is_numeric($saved['minimum_management_score'] ?? null)
                ? max(0, min(100, (int) $saved['minimum_management_score']))
                : 0,
            'BOOK_VALUE_WEIGHT' => $bookValueConfig['BOOK_VALUE_WEIGHT'],
            'EXCEPTIONAL_BOOK_VALUE' => $bookValueConfig['EXCEPTIONAL_BOOK_VALUE'],
            'AMAZING_BOOK_VALUE' => $bookValueConfig['AMAZING_BOOK_VALUE'],
            'operating_margin_expansion_thresholds' => $this->mergeOperatingMarginExpansionThresholds(
                $saved['operating_margin_expansion_thresholds'] ?? null,
                (array) ($default['operating_margin_expansion_thresholds'] ?? self::DEFAULT_OPERATING_MARGIN_EXPANSION_THRESHOLDS),
            ),
            'fcf_margin_expansion_thresholds' => $this->mergeOperatingMarginExpansionThresholds(
                $saved['fcf_margin_expansion_thresholds'] ?? null,
                (array) ($default['fcf_margin_expansion_thresholds'] ?? self::DEFAULT_FCF_MARGIN_EXPANSION_THRESHOLDS),
            ),
            'growth_synergy_bonus' => $this->mergeGrowthSynergyBonus(
                $saved['growth_synergy_bonus'] ?? null,
                (array) ($default['growth_synergy_bonus'] ?? self::DEFAULT_GROWTH_SYNERGY_BONUS),
            ),
            'ignition_bonus' => $this->mergeIgnitionBonus(
                $saved['ignition_bonus'] ?? null,
                (array) ($default['ignition_bonus'] ?? self::DEFAULT_IGNITION_BONUS),
            ),
            ...$this->mergeMarketCapRange($saved, $default, $globalMinMcap, $globalMaxMcap),
        ];
    }

    /**
     * Validate a saved `algorithm` key against BuySetupAlgorithmRegistry,
     * falling back to the setup type's default algorithm (or the
     * registry's default) when missing/unknown, rather than persisting a
     * broken configuration.
     */
    private function resolveAlgorithmKey(mixed $saved, mixed $default): string
    {
        if (is_string($saved) && BuySetupAlgorithmRegistry::has($saved)) {
            return $saved;
        }

        $default = is_string($default) ? $default : BuySetupAlgorithmRegistry::DEFAULT_KEY;

        return BuySetupAlgorithmRegistry::has($default) ? $default : BuySetupAlgorithmRegistry::DEFAULT_KEY;
    }

    /**
     * Merge/validate the per-setup-type market-cap eligibility range.
     *
     * Requires min_market_cap >= 0, max_market_cap > 0 and
     * min_market_cap <= max_market_cap. Missing or invalid input falls
     * back to the setup type's default range (which itself falls back to
     * the global scanner min/max_market_cap config/env values).
     *
     * @param  array<string, mixed>  $saved
     * @param  array<string, mixed>  $default
     * @return array{min_market_cap: int, max_market_cap: int}
     */
    private function mergeMarketCapRange(array $saved, array $default, int $globalMinMcap = self::DEFAULT_MIN_MARKET_CAP, int $globalMaxMcap = self::DEFAULT_MAX_MARKET_CAP): array
    {
        $defaultRange = [
            'min_market_cap' => $globalMinMcap,
            'max_market_cap' => $globalMaxMcap,
        ];

        if (! isset($saved['min_market_cap']) && ! isset($saved['max_market_cap'])) {
            return $defaultRange;
        }

        if (! is_numeric($saved['min_market_cap'] ?? null) || ! is_numeric($saved['max_market_cap'] ?? null)) {
            return $defaultRange;
        }

        $min = (int) $saved['min_market_cap'];
        $max = (int) $saved['max_market_cap'];

        if ($min < 0 || $max <= 0 || $min > $max) {
            return $defaultRange;
        }

        return ['min_market_cap' => $min, 'max_market_cap' => $max];
    }

    /**
     * Merge/validate the per-setup-type Book Value configuration.
     *
     * Enforces:
     * - BOOK_VALUE_WEIGHT >= 0
     * - 0 < AMAZING_BOOK_VALUE < EXCEPTIONAL_BOOK_VALUE
     *
     * Synchronizes `BOOK_VALUE_WEIGHT` and `score_weights.book_value.weight`
     * so callers and UI bindings can update either key interchangeably.
     *
     * @param  array<string, mixed>  $saved
     * @param  array<string, mixed>  $default
     * @param  array{weight: int, enabled: bool}  $mergedScoreWeight
     * @return array{BOOK_VALUE_WEIGHT: int, EXCEPTIONAL_BOOK_VALUE: float, AMAZING_BOOK_VALUE: float, enabled: bool}
     */
    private function mergeBookValueConfig(string $setupTypeKey, array $saved, array $default, array $mergedScoreWeight): array
    {
        $defaultWeight = (int) ($default['BOOK_VALUE_WEIGHT'] ?? self::BOOK_VALUE_WEIGHT);
        $defaultExceptional = (float) ($default['EXCEPTIONAL_BOOK_VALUE'] ?? self::EXCEPTIONAL_BOOK_VALUE);
        $defaultAmazing = (float) ($default['AMAZING_BOOK_VALUE'] ?? self::AMAZING_BOOK_VALUE);
        $defaultEnabled = (bool) ($default['score_weights']['book_value']['enabled'] ?? true);

        $savedWeights = (array) ($saved['score_weights'] ?? []);
        $rawSwEntry = $savedWeights['book_value'] ?? null;
        $hasSwWeight = is_array($rawSwEntry)
            ? array_key_exists('weight', $rawSwEntry)
            : $rawSwEntry !== null;
        $rawSwWeight = is_array($rawSwEntry) ? ($rawSwEntry['weight'] ?? null) : $rawSwEntry;
        $hasAllCapsWeight = array_key_exists('BOOK_VALUE_WEIGHT', $saved);
        $rawAllCapsWeight = $saved['BOOK_VALUE_WEIGHT'] ?? null;

        $resolvedRawWeight = $defaultWeight;
        if ($hasAllCapsWeight && $hasSwWeight) {
            $swInt = is_numeric($rawSwWeight) ? (int) $rawSwWeight : null;
            $acInt = is_numeric($rawAllCapsWeight) ? (int) $rawAllCapsWeight : null;
            if ($swInt === null || $acInt === null) {
                $resolvedRawWeight = -1;
            } elseif ($swInt === $acInt) {
                $resolvedRawWeight = $acInt;
            } else {
                $priorWeight = $this->priorPersistedBookValueWeight($setupTypeKey, $defaultWeight);
                if ($acInt !== $priorWeight && $swInt === $priorWeight) {
                    $resolvedRawWeight = $acInt;
                } elseif ($swInt !== $priorWeight && $acInt === $priorWeight) {
                    $resolvedRawWeight = $swInt;
                } else {
                    $resolvedRawWeight = $acInt;
                }
            }
        } elseif ($hasAllCapsWeight) {
            $resolvedRawWeight = is_numeric($rawAllCapsWeight) ? (int) $rawAllCapsWeight : -1;
        } elseif ($hasSwWeight) {
            $resolvedRawWeight = is_numeric($rawSwWeight) ? (int) $rawSwWeight : -1;
        }

        $weight = $resolvedRawWeight >= 0 ? $resolvedRawWeight : $defaultWeight;

        $enabled = is_array($rawSwEntry) && array_key_exists('enabled', $rawSwEntry)
            ? (bool) $rawSwEntry['enabled']
            : (bool) ($mergedScoreWeight['enabled'] ?? $defaultEnabled);

        $rawAmazing = $saved['AMAZING_BOOK_VALUE']
            ?? $saved['amazing_book_value']
            ?? $saved['book_value_thresholds']['AMAZING_BOOK_VALUE']
            ?? $saved['book_value_thresholds']['amazing_book_value']
            ?? $defaultAmazing;

        $rawExceptional = $saved['EXCEPTIONAL_BOOK_VALUE']
            ?? $saved['exceptional_book_value']
            ?? $saved['book_value_thresholds']['EXCEPTIONAL_BOOK_VALUE']
            ?? $saved['book_value_thresholds']['exceptional_book_value']
            ?? $defaultExceptional;

        $amazing = $defaultAmazing;
        $exceptional = $defaultExceptional;

        if (is_numeric($rawAmazing) && is_numeric($rawExceptional)) {
            $candidateAmazing = (float) $rawAmazing;
            $candidateExceptional = (float) $rawExceptional;
            if (
                is_finite($candidateAmazing)
                && is_finite($candidateExceptional)
                && $candidateAmazing > 0.0
                && $candidateAmazing < $candidateExceptional
            ) {
                $amazing = $candidateAmazing;
                $exceptional = $candidateExceptional;
            }
        }

        return [
            'BOOK_VALUE_WEIGHT' => $weight,
            'EXCEPTIONAL_BOOK_VALUE' => $exceptional,
            'AMAZING_BOOK_VALUE' => $amazing,
            'enabled' => $enabled,
        ];
    }

    private function priorPersistedBookValueWeight(string $setupTypeKey, int $fallback): int
    {
        try {
            $setting = Setting::query()->where('key', self::SETTING_KEY)->first();
            if ($setting && ! empty($setting->value)) {
                $decoded = json_decode($setting->value, true);
                $type = $decoded['setup_types'][$setupTypeKey] ?? null;
                if (is_array($type)) {
                    if (isset($type['BOOK_VALUE_WEIGHT']) && is_numeric($type['BOOK_VALUE_WEIGHT'])) {
                        return (int) $type['BOOK_VALUE_WEIGHT'];
                    }
                    $sw = $type['score_weights']['book_value'] ?? null;
                    if (is_array($sw) && isset($sw['weight']) && is_numeric($sw['weight'])) {
                        return (int) $sw['weight'];
                    }
                }
            }
        } catch (\Throwable) {
        }

        return $fallback;
    }

    /**
     * Merge/validate Operating Margin Expansion thresholds (basis points).
     *
     * All four thresholds must be present, numeric, positive, and strictly
     * increasing (threshold_25 < threshold_50 < threshold_75 <
     * threshold_100). Invalid input falls back to the setup type's default
     * thresholds rather than persisting a broken configuration.
     *
     * @param  array<string, int>  $default
     * @return array<string, int>
     */
    private function mergeOperatingMarginExpansionThresholds(mixed $saved, array $default): array
    {
        if (! is_array($saved)) {
            return $default;
        }

        $keys = ['threshold_25', 'threshold_50', 'threshold_75', 'threshold_100'];
        $values = [];
        foreach ($keys as $key) {
            if (! isset($saved[$key]) || ! is_numeric($saved[$key])) {
                return $default;
            }
            $values[$key] = (int) $saved[$key];
        }

        if (! (
            $values['threshold_25'] > 0
            && $values['threshold_25'] < $values['threshold_50']
            && $values['threshold_50'] < $values['threshold_75']
            && $values['threshold_75'] < $values['threshold_100']
        )) {
            return $default;
        }

        return $values;
    }

    /**
     * Merge/validate the Growth Synergy Bonus configuration.
     *
     * Requires max_points >= 0, min_sales_yoy >= 0, each threshold within
     * 0..100, and medium_threshold < strong_threshold <
     * exceptional_threshold. Invalid input falls back to the setup type's
     * default rather than persisting a broken configuration.
     *
     * @param  array<string, mixed>  $default
     * @return array<string, mixed>
     */
    private function mergeGrowthSynergyBonus(mixed $saved, array $default): array
    {
        $default = array_merge(self::DEFAULT_GROWTH_SYNERGY_BONUS, $default);

        if (! is_array($saved)) {
            return $default;
        }

        $numericKeys = ['max_points', 'min_sales_yoy', 'medium_threshold', 'strong_threshold', 'exceptional_threshold'];
        foreach ($numericKeys as $key) {
            if (! isset($saved[$key]) || ! is_numeric($saved[$key])) {
                return $default;
            }
        }

        $maxPoints = (int) $saved['max_points'];
        $minSalesYoy = (float) $saved['min_sales_yoy'];
        $medium = (float) $saved['medium_threshold'];
        $strong = (float) $saved['strong_threshold'];
        $exceptional = (float) $saved['exceptional_threshold'];

        if ($maxPoints < 0 || $minSalesYoy < 0) {
            return $default;
        }

        foreach ([$medium, $strong, $exceptional] as $threshold) {
            if ($threshold < 0 || $threshold > 100) {
                return $default;
            }
        }

        if (! ($medium < $strong && $strong < $exceptional)) {
            return $default;
        }

        $color = isset($saved['color']) && is_string($saved['color']) && trim($saved['color']) !== ''
            ? trim($saved['color'])
            : ($default['color'] ?? 'lightgreen');

        return [
            'enabled' => (bool) ($saved['enabled'] ?? $default['enabled'] ?? false),
            'color' => $color,
            'max_points' => $maxPoints,
            'min_sales_yoy' => $minSalesYoy,
            'medium_threshold' => $medium,
            'strong_threshold' => $strong,
            'exceptional_threshold' => $exceptional,
        ];
    }

    /**
     * Merge/validate the Ignition / Early Accumulation Bonus configuration.
     *
     * Requires:
     * - bonus_points >= 0
     * - min_base_days >= 1
     * - 0 <= min_volume_dry_up_pct <= 100
     * - price_led_min_relative_volume > 0
     * - price_led_min_price_change_pct >= 0
     * - volume_led_min_relative_volume > 0
     * - volume_led_min_price_change_pct >= 0
     * - full_bonus_max_post_gain_pct >= 0
     * - zero_bonus_post_gain_pct > full_bonus_max_post_gain_pct
     *
     * Invalid input falls back to the setup type's default rather than
     * persisting a broken configuration.
     *
     * @param  array<string, mixed>  $default
     * @return array<string, mixed>
     */
    private function mergeIgnitionBonus(mixed $saved, array $default): array
    {
        $default = array_merge(self::DEFAULT_IGNITION_BONUS, $default);

        if (! is_array($saved)) {
            return $default;
        }

        // Merge missing new values from defaults to maintain backwards compatibility
        // with existing saved configurations.
        $saved = array_merge($default, $saved);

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

        foreach ($numericKeys as $key) {
            if (! isset($saved[$key]) || ! is_numeric($saved[$key])) {
                return $default;
            }
        }

        $bonusPoints = (int) $saved['bonus_points'];
        $minBaseDays = (int) $saved['min_base_days'];
        $minVolumeDryUpPct = (float) $saved['min_volume_dry_up_pct'];
        $priceLedRvol = (float) $saved['price_led_min_relative_volume'];
        $priceLedPrice = (float) $saved['price_led_min_price_change_pct'];
        $volumeLedRvol = (float) $saved['volume_led_min_relative_volume'];
        $volumeLedPrice = (float) $saved['volume_led_min_price_change_pct'];
        $fullBonusMaxPostGainPct = (float) $saved['full_bonus_max_post_gain_pct'];
        $zeroBonusPostGainPct = (float) $saved['zero_bonus_post_gain_pct'];

        if ($bonusPoints < 0 || $minBaseDays < 1) {
            return $default;
        }

        if ($minVolumeDryUpPct < 0 || $minVolumeDryUpPct > 100) {
            return $default;
        }

        if ($priceLedRvol <= 0 || $priceLedPrice < 0) {
            return $default;
        }

        if ($volumeLedRvol <= 0 || $volumeLedPrice < 0) {
            return $default;
        }

        if ($fullBonusMaxPostGainPct < 0 || $zeroBonusPostGainPct <= $fullBonusMaxPostGainPct) {
            return $default;
        }

        $color = isset($saved['color']) && is_string($saved['color']) && trim($saved['color']) !== ''
            ? trim($saved['color'])
            : ($default['color'] ?? 'yellow');

        return [
            'bonus_points' => $bonusPoints,
            'color' => $color,
            'min_base_days' => $minBaseDays,
            'min_volume_dry_up_pct' => $minVolumeDryUpPct,
            'price_led_min_relative_volume' => $priceLedRvol,
            'price_led_min_price_change_pct' => $priceLedPrice,
            'volume_led_min_relative_volume' => $volumeLedRvol,
            'volume_led_min_price_change_pct' => $volumeLedPrice,
            'full_bonus_max_post_gain_pct' => $fullBonusMaxPostGainPct,
            'zero_bonus_post_gain_pct' => $zeroBonusPostGainPct,
        ];
    }

    /**
     * Sanitize input config before saving.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function sanitizeConfig(array $config): array
    {
        $sanitized = $this->mergeWithDefaults($config);

        // Additional normalization
        if (is_string($sanitized['exchanges'])) {
            $sanitized['exchanges'] = array_values(array_filter(array_map('trim', explode(',', $sanitized['exchanges']))));
        }
        if (is_string($sanitized['benchmark_symbols'])) {
            $sanitized['benchmark_symbols'] = array_values(array_filter(array_map('trim', explode(',', $sanitized['benchmark_symbols']))));
        }

        return $sanitized;
    }

    /**
     * Synchronize config changes to Laravel runtime config.
     *
     * @param  array<string, mixed>  $config
     */
    private function syncToRuntimeConfig(array $config): void
    {
        $isConfigBound = function_exists('config')
            && \Illuminate\Container\Container::getInstance()
            && \Illuminate\Container\Container::getInstance()->bound('config');

        if (! $isConfigBound) {
            return;
        }

        $setupTypesConfig = [];
        foreach ($config['setup_types'] as $key => $type) {
            $setupTypesConfig[$key] = [
                'enabled' => (bool) $type['enabled'],
                'label' => $type['label'],
            ];
        }

        $defaultType = $config['setup_types']['heartbeat_consolidation_spike'] ?? reset($config['setup_types']);

        $weights = [];
        if ($defaultType && isset($defaultType['score_weights'])) {
            foreach ($defaultType['score_weights'] as $k => $w) {
                $weights[$k] = (bool) ($w['enabled'] ?? true) ? (int) ($w['weight'] ?? 0) : 0;
            }
        }

        config([
            'market_data.buy_setup_scanner.enabled' => (bool) $config['scanner_enabled'],
            'market_data.buy_setup_scanner.equity_validation_enabled' => (bool) ($config['equity_validation_enabled'] ?? true),
            'market_data.buy_setup_scanner.min_setup_score' => (int) $config['min_setup_score'],
            'market_data.buy_setup_scanner.notify_min_setup_score' => (int) $config['notify_min_setup_score'],
            'market_data.buy_setup_scanner.min_heartbeat_score' => (int) $config['min_heartbeat_score'],
            'market_data.buy_setup_scanner.min_market_cap' => (int) $config['min_market_cap'],
            'market_data.buy_setup_scanner.max_market_cap' => (int) $config['max_market_cap'],
            'market_data.buy_setup_scanner.max_symbols_per_run' => (int) $config['max_symbols'],
            'market_data.buy_setup_scanner.exchanges' => (array) $config['exchanges'],
            'market_data.buy_setup_scanner.history_lookback_days' => (int) $config['history_lookback_days'],
            'market_data.buy_setup_scanner.benchmark_symbols' => (array) $config['benchmark_symbols'],
            'market_data.buy_setup_scanner.notification_email' => $config['notification_email'],
            'market_data.buy_setup_scanner.setup_types' => $setupTypesConfig,
            'market_data.buy_setup_scanner.score_weights' => $weights,
        ]);
    }
}
