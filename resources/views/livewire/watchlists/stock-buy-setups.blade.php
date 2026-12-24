<div class="space-y-6" wire:poll.30s
     x-data="{ modalOpen: false, selected: null }"
     x-on:keydown.escape.window="modalOpen = false; $wire.closeConfigModal()">
    <style>[x-cloak] { display: none !important; }</style>

    <div class="space-y-3">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-xl font-semibold sm:text-2xl">{{ __('Stock Buy Setups') }}</h1>
            <button type="button"
                    wire:click="openConfigModal"
                    class="inline-flex shrink-0 items-center justify-center p-1 text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-100 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-800 transition"
                    title="{{ __('Buy Setup Configuration') }}"
                    aria-label="{{ __('Buy Setup Configuration') }}">
                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.6 6.6 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                </svg>
            </button>
        </div>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('Filterable buy setup detections. Click any row for full score breakdown, fundamentals, and reason details.') }}
            </p>
            <button type="button" wire:click="clearFilters" class="da-btn-secondary self-start sm:shrink-0">
                {{ __('Reset filters') }}
            </button>
        </div>
    </div>

    @if ($flash)
        <div class="rounded-md border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm text-emerald-700
                    dark:border-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-200">
            {{ $flash }}
        </div>
    @endif

    <div class="da-card w-full p-3 sm:p-4">
        <div class="grid grid-cols-1 gap-2 sm:gap-3 md:grid-cols-9">
            <div>
                <label class="da-label">{{ __('Symbol') }}</label>
                <input type="text" wire:model.live.debounce.400ms="symbol" class="da-input uppercase" placeholder="AAPL">
            </div>
            <div>
                <label class="da-label">{{ __('Company') }}</label>
                <input type="text" wire:model.live.debounce.400ms="company" class="da-input" placeholder="Apple">
            </div>
            <div>
                <label class="da-label">{{ __('Setup type') }}</label>
                <select wire:model.live="setupType" class="da-input">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($setupTypes as $key => $label)
                        <option value="{{ $key }}">{{ __($label) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="da-label">{{ __('Min setup score') }}</label>
                <input type="number" step="1" wire:model.live.debounce.400ms="minScore" class="da-input">
            </div>
            <div>
                <label class="da-label">{{ __('Min market cap') }}</label>
                <input type="number" step="1" wire:model.live.debounce.400ms="minMarketCap" class="da-input">
            </div>
            <div>
                <label class="da-label">{{ __('Exchange') }}</label>
                <select wire:model.live="exchange" class="da-input">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($exchanges as $ex)
                        <option value="{{ $ex }}">{{ $ex }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="da-label">{{ __('Market cap category') }}</label>
                <select wire:model.live="marketCapCategory" class="da-input">
                    <option value="">{{ __('All') }}</option>
                    <option value="mega">Mega</option>
                    <option value="large">Large</option>
                    <option value="mid">Mid</option>
                    <option value="small">Small</option>
                </select>
            </div>
            <div>
                <label class="da-label">{{ __('Detected from') }}</label>
                <input type="date" wire:model.live="dateFrom" class="da-input">
            </div>
            <div>
                <label class="da-label">{{ __('Detected to') }}</label>
                <input type="date" wire:model.live="dateTo" class="da-input">
            </div>
        </div>
        <div class="mt-3 grid grid-cols-1 gap-2 sm:gap-3 md:grid-cols-5">
            <div>
                <label class="da-label">{{ __('Setup history') }}</label>
                <select wire:model.live="historyView" class="da-input">
                    <option value="latest">{{ __('Latest per stock and setup type') }}</option>
                    <option value="all">{{ __('All historical setups') }}</option>
                </select>
            </div>
            <div>
                <label class="da-label">{{ __('Sort by') }}</label>
                <select wire:model.live="sortBy" class="da-input">
                    <option value="setup_score">{{ __('Setup score') }}</option>
                    <option value="symbol">{{ __('Symbol') }}</option>
                    <option value="company_name">{{ __('Company') }}</option>
                    <option value="heartbeat_score">{{ __('Heartbeat score') }}</option>
                    <option value="detected_at">{{ __('Detected date') }}</option>
                    <option value="spike_date">{{ __('Spike date') }}</option>
                </select>
            </div>
            <div>
                <label class="da-label">{{ __('Direction') }}</label>
                <select wire:model.live="sortDirection" class="da-input">
                    <option value="desc">{{ __('Descending') }}</option>
                    <option value="asc">{{ __('Ascending') }}</option>
                </select>
            </div>
            <div>
                <label class="da-label">{{ __('Bonus type') }}</label>
                <select wire:model.live="bonusType" class="da-input">
                    <option value="any">{{ __('Any') }}</option>
                    <option value="ignition_accumulation">{{ __('Ignition accumulation') }}</option>
                    <option value="growth_synergy">{{ __('Growth synergy') }}</option>
                </select>
            </div>
            <div class="flex items-end">
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model.live="unwatchedOnly"> {{ __('Hide already-watched') }}
                </label>
            </div>
        </div>
    </div>

    <div class="da-card overflow-x-auto">
        <table class="da-table">
            <thead>
                <tr>
                    <th>
                        <button type="button" class="font-semibold underline-offset-4 hover:underline" wire:click="sortByColumn('symbol')">
                            {{ __('Symbol') }}
                            @if ($sortBy === 'symbol') {{ $sortDirection === 'asc' ? '▲' : '▼' }} @endif
                        </button>
                    </th>
                    <th>{{ __('Setup Type') }}</th>
                    <th class="text-right">
                        <button type="button" class="font-semibold underline-offset-4 hover:underline" wire:click="sortByColumn('setup_score')">
                            {{ __('Score') }}
                            @if ($sortBy === 'setup_score') {{ $sortDirection === 'asc' ? '▲' : '▼' }} @endif
                        </button>
                    </th>
                    <th>
                        <button type="button" class="font-semibold underline-offset-4 hover:underline" wire:click="sortByColumn('company_name')">
                            {{ __('Company') }}
                            @if ($sortBy === 'company_name') {{ $sortDirection === 'asc' ? '▲' : '▼' }} @endif
                        </button>
                    </th>
                    <th>{{ __('Exchange') }}</th>
                    <th class="text-right">{{ __('Price') }}</th>
                    <th class="text-right">{{ __('Market Cap') }}</th>
                    <th class="text-right">
                        <button type="button" class="font-semibold underline-offset-4 hover:underline" wire:click="sortByColumn('spike_date')">
                            {{ __('Spike Date') }}
                            @if ($sortBy === 'spike_date') {{ $sortDirection === 'asc' ? '▲' : '▼' }} @endif
                        </button>
                    </th>
                    <th class="text-right">{{ __('Spike Vol') }}</th>
                    <th class="text-right">{{ __('Base Days') }}</th>
                    <th class="text-right">{{ __('Range %') }}</th>
                    <th class="text-right">
                        <button type="button" class="font-semibold underline-offset-4 hover:underline" wire:click="sortByColumn('detected_at')">
                            {{ __('Detected') }}
                            @if ($sortBy === 'detected_at') {{ $sortDirection === 'asc' ? '▲' : '▼' }} @endif
                        </button>
                    </th>
                    <th class="text-right">{{ __('Action') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($alerts as $alert)
                    @php
                        $isWatched = $watched->contains(strtoupper($alert->symbol));
                        $breakdown = $scoreBreakdowns[$alert->id] ?? [];
                        $maxPossible = array_sum(array_column($breakdown, 'max'));
                        $breakdownWithPct = array_map(function ($item) use ($maxPossible) {
                            $max = (float) ($item['max'] ?? 0);
                            $points = (float) ($item['points'] ?? 0);
                            $pct = $max > 0 ? (int) round(($points / $max) * 100) : 0;
                            $displayPoints = isset($item['available']) && $item['available'] === false
                                ? 'N/A'
                                : (abs($points - round($points)) < 1e-9 ? (string) (int) round($points) : number_format($points, 2));
                            return array_merge($item, [
                                'pct' => $pct,
                                'display_points' => $displayPoints,
                            ]);
                        }, array_values($breakdown));

                        $ignBonus = $scorer->ignitionBonus($alert, $alert->setup_type);
                        $hasIgnitionBonus = ($ignBonus['points'] > 0);

                        $growthBonus = $scorer->growthSynergyBonus($alert, $alert->setup_type);
                        $hasGrowthBonus = ($growthBonus['points'] > 0);

                        $rowStyles = [];
                        if ($hasIgnitionBonus) {
                            $ignConfig = $configService->getIgnitionBonusConfig($alert->setup_type);
                            $ignColor = !empty($ignConfig['color']) ? $ignConfig['color'] : 'yellow';
                            $rowStyles[] = "background-color: {$ignColor};";
                        }
                        if ($hasGrowthBonus) {
                            $growthConfig = $configService->getGrowthSynergyBonusConfig($alert->setup_type);
                            $growthColor = !empty($growthConfig['color']) ? $growthConfig['color'] : 'lightgreen';
                            $rowStyles[] = "outline: 2px solid {$growthColor}; outline-offset: -2px;";
                        }
                        $rowStyleAttr = !empty($rowStyles) ? 'style="'.implode(' ', $rowStyles).'"' : '';

                        $modalData = [
                            'symbol' => $alert->symbol,
                            'setup_type' => $setupTypes[$alert->setup_type] ?? $alert->setup_type,
                            'setup_type_key' => $alert->setup_type,
                            'setup_score' => $alert->setup_score,
                            'raw_setup_score' => $alert->raw_setup_score ?? $alert->setup_score,
                            'heartbeat_score' => $alert->heartbeat_score,
                            'company' => $alert->company_name ?? '—',
                            'exchange' => $alert->exchange ?? '—',
                            'price' => $alert->price ? '$'.number_format((float) $alert->price, 2) : '—',
                            'market_cap' => $alert->market_cap ? '$'.number_format((float) $alert->market_cap) : '—',
                            'market_cap_category' => ucfirst((string) $alert->market_cap_category),
                            'shares_outstanding' => $alert->shares_outstanding ? number_format((int) $alert->shares_outstanding) : '—',
                            'float_shares' => $alert->float_shares ? number_format((int) $alert->float_shares) : '—',
                            'free_float' => $alert->free_float !== null ? number_format((float) $alert->free_float, 2).'%' : '—',
                            'avg_daily_volume' => $alert->avg_daily_volume ? number_format((int) $alert->avg_daily_volume) : '—',
                            'liquidity_turnover_pct' => $alert->liquidity_turnover_pct !== null ? number_format((float) $alert->liquidity_turnover_pct, 3).'%' : '—',
                            'liquidity_penalty_pct' => $alert->liquidity_penalty_pct ? number_format((float) $alert->liquidity_penalty_pct, 1).'%' : '0%',
                            'liquidity_penalty_points' => (int) ($alert->liquidity_penalty_points ?? 0),
                            'spike_date' => $alert->spike_date ? \Carbon\Carbon::parse($alert->spike_date)->toDateString() : '—',
                            'spike_volume' => number_format((int) $alert->spike_volume),
                            'prior_52w_max_volume' => number_format((int) $alert->prior_52w_max_volume),
                            'max_104w_volume' => number_format((int) $alert->max_104w_volume),
                            'is_52w_high_volume' => $alert->is_52w_high_volume ? 'Yes' : 'No',
                            'is_104w_high_volume' => $alert->is_104w_high_volume ? 'Yes' : 'No',
                            'days_since_previous_comparable_spike' => $alert->days_since_previous_comparable_spike ?? '—',
                            'spike_rarity_description' => $alert->spike_rarity_description ?? '—',
                            'base_start_date' => $alert->base_start_date ? \Carbon\Carbon::parse($alert->base_start_date)->toDateString() : '—',
                            'base_end_date' => $alert->base_end_date ? \Carbon\Carbon::parse($alert->base_end_date)->toDateString() : '—',
                            'base_duration_days' => $alert->base_duration_days ? $alert->base_duration_days.' days' : '—',
                            'base_high' => $alert->base_high ? '$'.number_format((float) $alert->base_high, 2) : '—',
                            'base_low' => $alert->base_low ? '$'.number_format((float) $alert->base_low, 2) : '—',
                            'range_compression_pct' => $alert->range_compression_pct !== null ? number_format((float) $alert->range_compression_pct, 2).'%' : '—',
                            'atr_contraction_ratio' => $alert->atr_contraction_ratio !== null ? number_format((float) $alert->atr_contraction_ratio, 2) : '—',
                            'volume_dry_up_score' => $alert->volume_dry_up_score !== null ? number_format(((float) $alert->volume_dry_up_score) * 100, 1).'%' : '—',
                            'slope' => $alert->slope !== null ? number_format((float) $alert->slope, 4) : '—',
                            'distance_to_breakout_pct' => $alert->distance_to_breakout_pct !== null ? number_format((float) $alert->distance_to_breakout_pct, 2).'%' : '—',
                            'ma_alignment' => $alert->ma_alignment ?? '—',
                            'relative_strength_score' => $alert->relative_strength_score !== null ? number_format((float) $alert->relative_strength_score, 1) : '—',
                            'quarterly_eps_growth_pct' => $alert->quarterly_eps_growth_pct !== null ? number_format((float) $alert->quarterly_eps_growth_pct, 1).'%' : '—',
                            'quarterly_revenue_growth_pct' => $alert->quarterly_revenue_growth_pct !== null ? number_format((float) $alert->quarterly_revenue_growth_pct, 1).'%' : '—',
                            'annual_eps_growth_pct' => $alert->annual_eps_growth_pct !== null ? number_format((float) $alert->annual_eps_growth_pct, 1).'%' : '—',
                            'roe_pct' => $alert->roe_pct !== null ? number_format((float) $alert->roe_pct, 1).'%' : '—',
                            'profit_margin_pct' => $alert->profit_margin_pct !== null ? number_format((float) $alert->profit_margin_pct, 1).'%' : '—',
                            'spike_relative_volume' => $alert->spike_relative_volume !== null ? number_format((float) $alert->spike_relative_volume, 1).'x' : '—',
                            'spike_price_change_pct' => $alert->spike_price_change_pct !== null ? ($alert->spike_price_change_pct >= 0 ? '+' : '').number_format((float) $alert->spike_price_change_pct, 1).'%' : '—',
                            'earnings_acceleration' => $alert->earnings_acceleration !== null ? number_format((float) $alert->earnings_acceleration, 1).' pts' : '—',
                            'sales_acceleration' => $alert->sales_acceleration !== null ? number_format((float) $alert->sales_acceleration, 1).' pts' : '—',
                            'eps_growth_sequence' => is_array($alert->eps_growth_sequence) ? implode(' → ', array_map(fn ($v) => $v.'%', $alert->eps_growth_sequence)) : '—',
                            'revenue_growth_sequence' => is_array($alert->revenue_growth_sequence) ? implode(' → ', array_map(fn ($v) => $v.'%', $alert->revenue_growth_sequence)) : '—',
                            'prior_ttm_operating_margin' => $alert->prior_ttm_operating_margin !== null ? number_format((float) $alert->prior_ttm_operating_margin * 100, 1).'%' : '—',
                            'current_ttm_operating_margin' => $alert->current_ttm_operating_margin !== null ? number_format((float) $alert->current_ttm_operating_margin * 100, 1).'%' : '—',
                            'operating_margin_expansion_bps' => $alert->operating_margin_expansion_bps !== null ? number_format((float) $alert->operating_margin_expansion_bps, 0).' bps' : '—',
                            'prior_ttm_fcf_margin' => $alert->prior_ttm_fcf_margin !== null ? number_format((float) $alert->prior_ttm_fcf_margin * 100, 1).'%' : '—',
                            'current_ttm_fcf_margin' => $alert->current_ttm_fcf_margin !== null ? number_format((float) $alert->current_ttm_fcf_margin * 100, 1).'%' : '—',
                            'fcf_margin_expansion_bps' => $alert->fcf_margin_expansion_bps !== null ? number_format((float) $alert->fcf_margin_expansion_bps, 0).' bps' : '—',
                            'book_value_per_share' => ($alert->book_value_per_share !== null && (float) $alert->book_value_per_share > 0 && round((float) $alert->book_value_per_share, 2) > 0) ? '$'.number_format((float) $alert->book_value_per_share, 2) : '—',
                            'price_to_book_ratio' => (isset($breakdownWithPct['book_value']['pb_ratio']) && $breakdownWithPct['book_value']['pb_ratio'] !== null && (float) $breakdownWithPct['book_value']['pb_ratio'] >= 0.01)
                                ? number_format((float) $breakdownWithPct['book_value']['pb_ratio'], 2)
                                : (($alert->price_to_book_ratio !== null && (float) $alert->price_to_book_ratio >= 0.01 && round((float) $alert->price_to_book_ratio, 2) > 0) ? number_format((float) $alert->price_to_book_ratio, 2) : 'N/A'),
                            'reason_summary' => $alert->reason_summary ?? '—',
                            'status' => ucfirst((string) $alert->status),
                            'detected_at' => $alert->detected_at ? \Carbon\Carbon::parse($alert->detected_at)->toDateTimeString() : '—',
                            'sent_at' => $alert->sent_at ? \Carbon\Carbon::parse($alert->sent_at)->toDateTimeString() : '—',
                            'score_breakdown' => $breakdownWithPct,
                        ];
                    @endphp
                    <tr class="cursor-pointer {{ $hasIgnitionBonus ? 'text-zinc-950 dark:text-zinc-950 hover:opacity-90' : 'hover:bg-zinc-50 dark:hover:bg-zinc-900/50' }}"
                        {!! $rowStyleAttr !!}
                        x-on:click="selected = @js($modalData); modalOpen = true">
                        <td class="font-semibold">
                            <x-ticker-link :symbol="$alert->symbol" />
                        </td>
                        <td class="whitespace-nowrap text-xs">{{ $setupTypes[$alert->setup_type] ?? $alert->setup_type }}</td>
                        <td class="text-right font-semibold text-sky-600 dark:text-sky-400">{{ $alert->setup_score }}</td>
                        <td>{{ $alert->company_name ?? '—' }}</td>
                        <td>{{ $alert->exchange ?? '—' }}</td>
                        <td class="text-right">{{ $alert->price ? '$'.number_format((float) $alert->price, 2) : '—' }}</td>
                        <td class="text-right">{{ $alert->market_cap ? '$'.number_format((float) $alert->market_cap) : '—' }}</td>
                        <td class="text-right whitespace-nowrap">{{ $alert->spike_date ? \Carbon\Carbon::parse($alert->spike_date)->toDateString() : '—' }}</td>
                        <td class="text-right">{{ number_format((int) $alert->spike_volume) }}</td>
                        <td class="text-right">{{ $alert->base_duration_days ?? '—' }}</td>
                        <td class="text-right">{{ $alert->range_compression_pct !== null ? number_format((float) $alert->range_compression_pct, 1).'%' : '—' }}</td>
                        <td class="text-right whitespace-nowrap text-xs text-zinc-500">
                            {{ $alert->detected_at ? \Carbon\Carbon::parse($alert->detected_at)->diffForHumans() : '—' }}
                        </td>
                        <td class="text-right whitespace-nowrap" x-on:click.stop>
                            @if ($isWatched)
                                <span class="text-xs text-zinc-500">{{ __('Already watched') }}</span>
                            @else
                                <button type="button"
                                        wire:click="addToWatchlist({{ $alert->id }})"
                                        class="da-btn-primary text-xs">
                                    {{ __('Add to Setup') }}
                                </button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="13" class="text-center text-sm text-zinc-500 py-6">
                            @if (auth()->user()?->isGuest() && $alerts->total() > 0)
                                {{ __('Guest preview is clamped to page 4. This dataset contains :count results across :pages page(s). Subscribe to access all pages starting from Page 1.', ['count' => $alerts->total(), 'pages' => $alerts->lastPage()]) }}
                            @else
                                {{ __('No stock buy setup alerts yet.') }}
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="mt-4">
            @if (auth()->user()?->isGuest())
                <x-guest-preview-banner :paginator="$alerts" item-name="setups" />
            @else
                {{ $alerts->links() }}
            @endif
        </div>
    </div>

    {{-- Detail Modal --}}
    <div x-cloak x-show="modalOpen" class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="setup-detail-title" role="dialog" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4 sm:p-6">
            <div x-show="modalOpen" x-transition.opacity class="fixed inset-0 bg-zinc-950/60 backdrop-blur-sm" x-on:click="modalOpen = false"></div>

            <div x-show="modalOpen"
                 x-transition
                 class="relative w-[95vw] max-w-[1400px] overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-zinc-200 dark:bg-zinc-950 dark:ring-zinc-800">
                <div class="flex items-start justify-between gap-4 border-b border-zinc-200 bg-zinc-50 px-6 py-5 dark:border-zinc-800 dark:bg-zinc-900/80">
                    <div>
                        <div class="flex flex-wrap items-center gap-3">
                            <h2 id="setup-detail-title" class="text-2xl font-semibold" x-text="selected?.symbol ?? ''"></h2>
                            <span class="rounded-full bg-sky-100 px-3 py-1 text-xs font-medium text-sky-700 dark:bg-sky-900/60 dark:text-sky-200" x-text="selected?.setup_type ?? ''"></span>
                            <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-900/60 dark:text-emerald-200">
                                {{ __('Setup score') }}: <span x-text="selected?.setup_score ?? '—'"></span>
                            </span>
                        </div>
                        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400" x-text="selected?.company ?? '—'"></p>
                    </div>
                    <div class="flex items-center gap-2">
                        <template x-if="selected?.symbol">
                            <a :href="'{{ route('stocks.show', ['symbol' => '__SYMBOL__']) }}'.replace('__SYMBOL__', encodeURIComponent(selected.symbol))"
                               class="da-btn da-btn-secondary text-xs gap-1 py-1.5 px-3"
                               wire:navigate>
                                <flux:icon icon="chart-bar" variant="mini" class="size-3.5" />
                                <span>{{ __('Open Stock Page') }}</span>
                            </a>
                        </template>
                        <button type="button" class="rounded-full p-2 text-zinc-500 hover:bg-zinc-200 hover:text-zinc-900 dark:hover:bg-zinc-800 dark:hover:text-white" x-on:click="modalOpen = false">
                            <span class="sr-only">{{ __('Close') }}</span>
                            ✕
                        </button>
                    </div>
                </div>

                <div class="max-h-[78vh] overflow-y-auto px-6 py-5">
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                        {{-- Column 1: Core setup + Technical details --}}
                        <div class="space-y-4">
                            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                                <h3 class="mb-3 font-semibold">{{ __('Core setup') }}</h3>
                                <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                                    <dt class="text-zinc-500">{{ __('Symbol') }}</dt><dd class="text-right font-medium" x-text="selected?.symbol"></dd>
                                    <dt class="text-zinc-500">{{ __('Setup type') }}</dt><dd class="text-right font-medium" x-text="selected?.setup_type"></dd>
                                    <dt class="text-zinc-500">{{ __('Setup score') }}</dt><dd class="text-right font-medium" x-text="selected?.setup_score"></dd>
                                    <dt class="text-zinc-500">{{ __('Raw setup score') }}</dt><dd class="text-right font-medium" x-text="selected?.raw_setup_score"></dd>
                                    <dt class="text-zinc-500">{{ __('Heartbeat') }}</dt><dd class="text-right font-medium" x-text="selected?.heartbeat_score"></dd>
                                    <dt class="text-zinc-500">{{ __('Status') }}</dt><dd class="text-right font-medium" x-text="selected?.status"></dd>
                                    <dt class="text-zinc-500">{{ __('Detected') }}</dt><dd class="text-right font-medium" x-text="selected?.detected_at"></dd>
                                    <dt class="text-zinc-500">{{ __('Sent') }}</dt><dd class="text-right font-medium" x-text="selected?.sent_at"></dd>
                                </dl>
                            </div>

                            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                                <h3 class="mb-3 font-semibold">{{ __('Technical details') }}</h3>
                                <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                                    <dt class="text-zinc-500">{{ __('Spike date') }}</dt><dd class="text-right font-medium" x-text="selected?.spike_date"></dd>
                                    <dt class="text-zinc-500">{{ __('Spike volume') }}</dt><dd class="text-right font-medium" x-text="selected?.spike_volume"></dd>
                                    <dt class="text-zinc-500">{{ __('Prior 52w max vol') }}</dt><dd class="text-right font-medium" x-text="selected?.prior_52w_max_volume"></dd>
                                    <dt class="text-zinc-500">{{ __('Max 104w volume') }}</dt><dd class="text-right font-medium" x-text="selected?.max_104w_volume"></dd>
                                    <dt class="text-zinc-500">{{ __('52w high-volume spike') }}</dt><dd class="text-right font-medium" x-text="selected?.is_52w_high_volume"></dd>
                                    <dt class="text-zinc-500">{{ __('104w high-volume spike') }}</dt><dd class="text-right font-medium" x-text="selected?.is_104w_high_volume"></dd>
                                    <dt class="text-zinc-500">{{ __('Days since comparable spike') }}</dt><dd class="text-right font-medium" x-text="selected?.days_since_previous_comparable_spike"></dd>
                                    <dt class="text-zinc-500">{{ __('Base start') }}</dt><dd class="text-right font-medium" x-text="selected?.base_start_date"></dd>
                                    <dt class="text-zinc-500">{{ __('Base end') }}</dt><dd class="text-right font-medium" x-text="selected?.base_end_date"></dd>
                                    <dt class="text-zinc-500">{{ __('Base days') }}</dt><dd class="text-right font-medium" x-text="selected?.base_duration_days"></dd>
                                    <dt class="text-zinc-500">{{ __('Base high') }}</dt><dd class="text-right font-medium" x-text="selected?.base_high"></dd>
                                    <dt class="text-zinc-500">{{ __('Base low') }}</dt><dd class="text-right font-medium" x-text="selected?.base_low"></dd>
                                    <dt class="text-zinc-500">{{ __('Range compression') }}</dt><dd class="text-right font-medium" x-text="selected?.range_compression_pct"></dd>
                                    <dt class="text-zinc-500">{{ __('ATR ratio') }}</dt><dd class="text-right font-medium" x-text="selected?.atr_contraction_ratio"></dd>
                                    <dt class="text-zinc-500">{{ __('Volume dry-up') }}</dt><dd class="text-right font-medium" x-text="selected?.volume_dry_up_score"></dd>
                                    <dt class="text-zinc-500">{{ __('Slope') }}</dt><dd class="text-right font-medium" x-text="selected?.slope"></dd>
                                    <dt class="text-zinc-500">{{ __('Distance to BO') }}</dt><dd class="text-right font-medium" x-text="selected?.distance_to_breakout_pct"></dd>
                                    <dt class="text-zinc-500">{{ __('MA alignment') }}</dt><dd class="text-right font-medium" x-text="selected?.ma_alignment"></dd>
                                    <dt class="text-zinc-500">{{ __('Relative strength') }}</dt><dd class="text-right font-medium" x-text="selected?.relative_strength_score"></dd>
                                </dl>
                            </div>
                        </div>

                        {{-- Column 2: Market data + Fundamentals --}}
                        <div class="space-y-4">
                            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                                <h3 class="mb-3 font-semibold">{{ __('Market data') }}</h3>
                                <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                                    <dt class="text-zinc-500">{{ __('Company') }}</dt><dd class="text-right font-medium" x-text="selected?.company"></dd>
                                    <dt class="text-zinc-500">{{ __('Exchange') }}</dt><dd class="text-right font-medium" x-text="selected?.exchange"></dd>
                                    <dt class="text-zinc-500">{{ __('Price') }}</dt><dd class="text-right font-medium" x-text="selected?.price"></dd>
                                    <dt class="text-zinc-500">{{ __('Market cap') }}</dt><dd class="text-right font-medium" x-text="selected?.market_cap"></dd>
                                    <dt class="text-zinc-500">{{ __('Mcap cat.') }}</dt><dd class="text-right font-medium" x-text="selected?.market_cap_category"></dd>
                                    <dt class="text-zinc-500">{{ __('Shares out') }}</dt><dd class="text-right font-medium" x-text="selected?.shares_outstanding"></dd>
                                    <dt class="text-zinc-500">{{ __('Float shares') }}</dt><dd class="text-right font-medium" x-text="selected?.float_shares"></dd>
                                    <dt class="text-zinc-500">{{ __('Free float') }}</dt><dd class="text-right font-medium" x-text="selected?.free_float"></dd>
                                    <dt class="text-zinc-500">{{ __('Avg daily volume') }}</dt><dd class="text-right font-medium" x-text="selected?.avg_daily_volume"></dd>
                                    <dt class="text-zinc-500">{{ __('Liquidity turnover') }}</dt><dd class="text-right font-medium" x-text="selected?.liquidity_turnover_pct"></dd>
                                    <dt class="text-zinc-500">{{ __('Liquidity penalty') }}</dt><dd class="text-right font-medium"><span x-text="selected?.liquidity_penalty_pct"></span> <span class="text-zinc-400">(<span x-text="selected?.liquidity_penalty_points"></span> pts)</span></dd>
                                </dl>
                            </div>

                            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                                <h3 class="mb-3 font-semibold">{{ __('Fundamentals') }}</h3>
                                <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                                    <dt class="text-zinc-500">{{ __('EPS YoY') }}</dt><dd class="text-right font-medium" x-text="selected?.quarterly_eps_growth_pct"></dd>
                                    <dt class="text-zinc-500">{{ __('EPS acceleration') }}</dt><dd class="text-right font-medium" x-text="selected?.earnings_acceleration"></dd>
                                    <dt class="text-zinc-500">{{ __('EPS sequence') }}</dt><dd class="text-right font-medium" x-text="selected?.eps_growth_sequence"></dd>
                                    <dt class="text-zinc-500">{{ __('Sales YoY') }}</dt><dd class="text-right font-medium" x-text="selected?.quarterly_revenue_growth_pct"></dd>
                                    <dt class="text-zinc-500">{{ __('Sales acceleration') }}</dt><dd class="text-right font-medium" x-text="selected?.sales_acceleration"></dd>
                                    <dt class="text-zinc-500">{{ __('Sales sequence') }}</dt><dd class="text-right font-medium" x-text="selected?.revenue_growth_sequence"></dd>
                                    <dt class="text-zinc-500">{{ __('Annual EPS growth') }}</dt><dd class="text-right font-medium" x-text="selected?.annual_eps_growth_pct"></dd>
                                    <dt class="text-zinc-500">{{ __('ROE') }}</dt><dd class="text-right font-medium" x-text="selected?.roe_pct"></dd>
                                    <dt class="text-zinc-500">{{ __('Profit margin') }}</dt><dd class="text-right font-medium" x-text="selected?.profit_margin_pct"></dd>
                                    <dt class="text-zinc-500">{{ __('Spike relative volume') }}</dt><dd class="text-right font-medium" x-text="selected?.spike_relative_volume"></dd>
                                    <dt class="text-zinc-500">{{ __('Prior TTM op. margin') }}</dt><dd class="text-right font-medium" x-text="selected?.prior_ttm_operating_margin"></dd>
                                    <dt class="text-zinc-500">{{ __('Current TTM op. margin') }}</dt><dd class="text-right font-medium" x-text="selected?.current_ttm_operating_margin"></dd>
                                    <dt class="text-zinc-500">{{ __('Op. margin expansion (bps)') }}</dt><dd class="text-right font-medium" x-text="selected?.operating_margin_expansion_bps"></dd>
                                    <dt class="text-zinc-500">{{ __('Prior TTM FCF margin') }}</dt><dd class="text-right font-medium" x-text="selected?.prior_ttm_fcf_margin"></dd>
                                    <dt class="text-zinc-500">{{ __('Current TTM FCF margin') }}</dt><dd class="text-right font-medium" x-text="selected?.current_ttm_fcf_margin"></dd>
                                    <dt class="text-zinc-500">{{ __('FCF margin expansion (bps)') }}</dt><dd class="text-right font-medium" x-text="selected?.fcf_margin_expansion_bps"></dd>
                                    <dt class="text-zinc-500">{{ __('Book value / share') }}</dt><dd class="text-right font-medium" x-text="selected?.book_value_per_share"></dd>
                                    <dt class="text-zinc-500">{{ __('P/B ratio') }}</dt><dd class="text-right font-medium" x-text="selected?.price_to_book_ratio"></dd>
                                </dl>
                            </div>
                        </div>

                        {{-- Column 3: Reason + Score breakdown --}}
                        <div class="space-y-4">
                            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                                <h3 class="mb-3 font-semibold">{{ __('Reason') }}</h3>
                                <template x-if="selected?.reason_summary">
                                    <div class="space-y-3">
                                        <template x-for="(paragraph, idx) in selected.reason_summary.split('\n\n')" :key="idx">
                                            <p class="whitespace-pre-line text-sm leading-6 text-zinc-700 dark:text-zinc-300">
                                                <template x-if="paragraph.includes('\n')">
                                                    <span>
                                                        <span class="font-semibold text-zinc-500 dark:text-zinc-400" x-text="paragraph.split('\n')[0]"></span><br>
                                                        <span x-text="paragraph.split('\n').slice(1).join('\n')"></span>
                                                    </span>
                                                </template>
                                                <template x-if="! paragraph.includes('\n')">
                                                    <span x-text="paragraph"></span>
                                                </template>
                                            </p>
                                        </template>
                                    </div>
                                </template>
                                <template x-if="! selected?.reason_summary">
                                    <p class="text-sm text-zinc-500 dark:text-zinc-400">—</p>
                                </template>
                            </div>

                            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                                <h3 class="mb-3 font-semibold">{{ __('Score breakdown') }}</h3>
                                <template x-if="selected?.score_breakdown?.length">
                                    <div class="space-y-3">
                                        <template x-for="component in selected.score_breakdown" :key="component.label">
                                            <div>
                                                <div class="mb-1 flex justify-between gap-3 text-xs text-zinc-500 dark:text-zinc-400">
                                                    <span x-text="component.label"></span>
                                                    <span x-show="component.available === false">N/A</span>
                                                    <span x-show="component.available !== false"><span x-text="component.display_points ?? component.points"></span>/<span x-text="component.max"></span></span>
                                                </div>
                                                <div class="h-2 rounded-full bg-zinc-200 dark:bg-zinc-800">
                                                    <div class="h-2 rounded-full bg-emerald-500" :style="`width: ${component.pct}%`"></div>
                                                </div>
                                                <div class="mt-1 text-[11px] text-zinc-400 whitespace-pre-line" x-show="component.value" x-text="component.value"></div>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                                <template x-if="! selected?.score_breakdown?.length">
                                    <p class="text-sm text-zinc-500">{{ __('No score breakdown available.') }}</p>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Configuration Modal Dialog --}}
    @if ($configModalOpen)
        <div x-cloak class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="buy-setup-config-title" role="dialog" aria-modal="true">
            <div class="flex min-h-full items-center justify-center p-4 sm:p-6">
                <div class="fixed inset-0 bg-zinc-950/60 backdrop-blur-sm" wire:click="closeConfigModal"></div>

                <div class="relative w-full max-w-5xl overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-zinc-200 dark:bg-zinc-950 dark:ring-zinc-800">
                    {{-- Modal Header --}}
                    <div class="flex items-start justify-between gap-4 border-b border-zinc-200 bg-zinc-50 px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900/80">
                        <div>
                            <h2 id="buy-setup-config-title" class="text-xl font-semibold flex items-center gap-2">
                                <svg class="size-5 text-sky-600 dark:text-sky-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.6 6.6 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                </svg>
                                {{ __('Buy Setup Configuration') }}
                            </h2>
                            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ __('Configure buy setup parameters, scanner settings, setup types, and score component weights.') }}
                            </p>
                        </div>
                        <button type="button" class="rounded-full p-2 text-zinc-500 hover:bg-zinc-200 hover:text-zinc-900 dark:hover:bg-zinc-800 dark:hover:text-white" wire:click="closeConfigModal">
                            <span class="sr-only">{{ __('Close') }}</span>
                            ✕
                        </button>
                    </div>

                    {{-- Navigation Tabs --}}
                    <div class="flex border-b border-zinc-200 px-6 bg-zinc-50/50 dark:border-zinc-800 dark:bg-zinc-900/40 text-sm">
                        <button type="button"
                                wire:click="$set('configTab', 'types')"
                                class="border-b-2 px-4 py-2.5 font-medium transition {{ $configTab === 'types' ? 'border-sky-500 text-sky-600 dark:text-sky-400' : 'border-transparent text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' }}">
                            {{ __('Setup Types & Scoring') }}
                        </button>
                        <button type="button"
                                wire:click="$set('configTab', 'scanner')"
                                class="border-b-2 px-4 py-2.5 font-medium transition {{ $configTab === 'scanner' ? 'border-sky-500 text-sky-600 dark:text-sky-400' : 'border-transparent text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' }}">
                            {{ __('Scanner & Global Filters') }}
                        </button>
                    </div>

                    {{-- Flash Alert inside Modal --}}
                    @if ($configFlash)
                        <div class="mx-6 mt-4 rounded-md border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm text-emerald-700 dark:border-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-200">
                            {{ $configFlash }}
                        </div>
                    @endif

                    {{-- Modal Body --}}
                    <div class="max-h-[68vh] overflow-y-auto px-6 py-5 space-y-6">
                        @if ($configTab === 'types')
                            {{-- Setup Types Selection and Management --}}
                            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800 bg-zinc-50/50 dark:bg-zinc-900/30 space-y-4">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div class="flex-1">
                                        <label class="da-label font-semibold">{{ __('Selected Setup Type') }}</label>
                                        <div class="flex items-center gap-2">
                                            <select wire:model.live="selectedConfigSetupType" class="da-input font-medium">
                                                @foreach ($configState['setup_types'] ?? [] as $tKey => $tVal)
                                                    <option value="{{ $tKey }}">
                                                        {{ $tVal['label'] ?? $tKey }} {{ empty($tVal['enabled']) ? ' (Disabled)' : '' }}
                                                    </option>
                                                @endforeach
                                            </select>

                                            @if ($selectedConfigSetupType !== 'heartbeat_consolidation_spike')
                                                <button type="button"
                                                        wire:click="removeSetupType('{{ $selectedConfigSetupType }}')"
                                                        wire:confirm="Are you sure you want to delete this setup type?"
                                                        class="da-btn-danger text-xs whitespace-nowrap">
                                                    {{ __('Delete Type') }}
                                                </button>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-3 pt-4 sm:pt-0">
                                        <label class="inline-flex items-center gap-2 text-sm font-medium">
                                            <input type="checkbox"
                                                   wire:key="type-enabled-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.enabled"
                                                   class="rounded border-zinc-300 text-sky-600 focus:ring-sky-500 size-4">
                                            {{ __('Setup Type Enabled') }}
                                        </label>
                                    </div>
                                </div>

                                <div>
                                    <label class="da-label">{{ __('Display Label') }}</label>
                                    <input type="text"
                                           wire:key="type-label-{{ $selectedConfigSetupType }}"
                                           wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.label"
                                           class="da-input"
                                           placeholder="Setup Type Name">
                                </div>

                                <div>
                                    <label class="da-label">{{ __('Detection Algorithm') }}</label>
                                    <select wire:key="type-algorithm-{{ $selectedConfigSetupType }}"
                                            wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.algorithm"
                                            class="da-input">
                                        @foreach ($algorithmOptions as $algoKey => $algoLabel)
                                            <option value="{{ $algoKey }}">{{ $algoLabel }}</option>
                                        @endforeach
                                    </select>
                                    <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-1">
                                        {{ __('Which detection logic this setup type runs, independent of its name/label above. Defaults to the setup type\'s own algorithm.') }}
                                    </p>
                                </div>

                                {{-- Add New Setup Type Section --}}
                                <div class="border-t border-zinc-200 dark:border-zinc-800 pt-3">
                                    <label class="da-label text-xs font-semibold text-zinc-500 uppercase tracking-wider">{{ __('Add New Setup Type') }}</label>
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 mt-1">
                                        <input type="text"
                                               wire:model="newSetupTypeKey"
                                               class="da-input text-xs"
                                               placeholder="Key (e.g. range_breakout)">
                                        <input type="text"
                                               wire:model="newSetupTypeLabel"
                                               class="da-input text-xs"
                                               placeholder="Label (e.g. Range Breakout)">
                                        <button type="button"
                                                wire:click="addSetupType"
                                                class="da-btn-secondary text-xs whitespace-nowrap">
                                            + {{ __('Add Setup Type') }}
                                        </button>
                                    </div>
                                    @error('newSetupTypeKey') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                                    @error('newSetupTypeLabel') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            </div>

                            <div wire:key="setup-type-config-panel-{{ $selectedConfigSetupType }}" class="space-y-6">
                                {{-- Technical Parameters for Selected Setup Type --}}
                                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                                    <h3 class="mb-3 font-semibold text-sm uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                                        {{ __('Technical Thresholds') }} ({{ $configState['setup_types'][$selectedConfigSetupType]['label'] ?? $selectedConfigSetupType }})
                                    </h3>
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                        <div>
                                            <label class="da-label">{{ __('Recent Spike Window (Days)') }}</label>
                                            <input type="number" step="1" wire:key="type-spike-window-{{ $selectedConfigSetupType }}" wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.recent_spike_window_days" class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Max Spike Age (Days)') }}</label>
                                            <input type="number" step="1" wire:key="type-spike-age-{{ $selectedConfigSetupType }}" wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.max_spike_age_days" class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Min Base Days') }}</label>
                                            <input type="number" step="1" wire:key="type-min-base-{{ $selectedConfigSetupType }}" wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.min_base_days" class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Max Base Days') }}</label>
                                            <input type="number" step="1" wire:key="type-max-base-{{ $selectedConfigSetupType }}" wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.max_base_days" class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Max Range Compression (%)') }}</label>
                                            <input type="number" step="0.1" wire:key="type-max-range-{{ $selectedConfigSetupType }}" wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.max_range_compression_pct" class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Max ATR Ratio') }}</label>
                                            <input type="number" step="0.01" wire:key="type-max-atr-{{ $selectedConfigSetupType }}" wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.max_atr_ratio" class="da-input">
                                        </div>
                                    </div>
                                </div>

                                {{-- Sleepy Volume Penalties --}}
                                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                                    <h3 class="mb-3 font-semibold text-sm uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                                        {{ __('Sleepy-Volume Liquidity Penalties (%)') }}
                                    </h3>
                                    <p class="text-xs text-zinc-500 dark:text-zinc-400 mb-3">
                                        {{ __('Max percentage score deduction applied based on turnover (average daily volume / float shares).') }}
                                    </p>
                                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                                        <div>
                                            <label class="da-label">{{ __('Large Cap Penalty %') }}</label>
                                            <input type="number" step="1" wire:key="type-sleepy-large-{{ $selectedConfigSetupType }}" wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.sleepy_volume_large_cap_penalty_pct" class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Medium Cap Penalty %') }}</label>
                                            <input type="number" step="1" wire:key="type-sleepy-med-{{ $selectedConfigSetupType }}" wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.sleepy_volume_medium_cap_penalty_pct" class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Small Cap Penalty %') }}</label>
                                            <input type="number" step="1" wire:key="type-sleepy-small-{{ $selectedConfigSetupType }}" wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.sleepy_volume_small_cap_penalty_pct" class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Micro Cap Penalty %') }}</label>
                                            <input type="number" step="1" wire:key="type-sleepy-micro-{{ $selectedConfigSetupType }}" wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.sleepy_volume_micro_cap_penalty_pct" class="da-input">
                                        </div>
                                    </div>
                                </div>

                                {{-- Prior-Year Revenue Sales-Acceleration Penalties --}}
                                @php
                                    $currentPenalties = $configState['setup_types'][$selectedConfigSetupType]['prior_year_revenue_penalties'] ?? [];
                                @endphp
                                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800 space-y-3">
                                    <div class="flex items-center justify-between">
                                        <div>
                                            <h3 class="font-semibold text-sm uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                                                {{ __('Prior-Year Revenue Penalties') }}
                                            </h3>
                                            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                                {{ __('Dampens sales-acceleration bonus points when prior-year revenue is below configured floor thresholds (0 to 10 levels).') }}
                                            </p>
                                        </div>
                                        @if (count($currentPenalties) < 10)
                                            <button type="button"
                                                    wire:click="addPriorYearRevenuePenalty('{{ $selectedConfigSetupType }}')"
                                                    class="da-btn-secondary text-xs whitespace-nowrap">
                                                + {{ __('Add Penalty Level') }}
                                            </button>
                                        @endif
                                    </div>

                                    @if (empty($currentPenalties))
                                        <p class="text-xs text-zinc-500 italic py-2">
                                            {{ __('No prior-year revenue penalties configured for this setup type (0% penalty applied).') }}
                                        </p>
                                    @else
                                        <div class="overflow-x-auto">
                                            <table class="da-table text-sm">
                                                <thead>
                                                    <tr>
                                                        <th>{{ __('Prior-Year Revenue Floor (< $)') }}</th>
                                                        <th>{{ __('Sales Accel Penalty (%)') }}</th>
                                                        <th class="w-16 text-center">{{ __('Action') }}</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($currentPenalties as $pIdx => $penalty)
                                                        <tr wire:key="type-penalty-row-{{ $selectedConfigSetupType }}-{{ $pIdx }}">
                                                            <td>
                                                                <input type="number"
                                                                       step="1000"
                                                                       min="0"
                                                                       wire:key="type-penalty-thresh-{{ $selectedConfigSetupType }}-{{ $pIdx }}"
                                                                       wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.prior_year_revenue_penalties.{{ $pIdx }}.threshold"
                                                                       class="da-input py-1 text-xs"
                                                                       placeholder="e.g. 100000">
                                                            </td>
                                                            <td>
                                                                <input type="number"
                                                                       step="1"
                                                                       min="0"
                                                                       max="100"
                                                                       wire:key="type-penalty-pct-{{ $selectedConfigSetupType }}-{{ $pIdx }}"
                                                                       wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.prior_year_revenue_penalties.{{ $pIdx }}.penalty_pct"
                                                                       class="da-input py-1 text-xs"
                                                                       placeholder="e.g. 25">
                                                            </td>
                                                            <td class="text-center">
                                                                <button type="button"
                                                                        wire:click="removePriorYearRevenuePenalty({{ $pIdx }}, '{{ $selectedConfigSetupType }}')"
                                                                        class="text-rose-500 hover:text-rose-700 text-xs font-semibold p-1"
                                                                        title="{{ __('Remove') }}">
                                                                    ✕
                                                                </button>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @endif
                                </div>

                                {{-- Weighted Score Components --}}
                                @php
                                    $currentTypeWeights = $configState['setup_types'][$selectedConfigSetupType]['score_weights'] ?? [];
                                    $totalWeightSum = collect($currentTypeWeights)
                                        ->filter(fn ($w) => is_array($w) ? (bool) ($w['enabled'] ?? true) : true)
                                        ->sum(fn ($w) => is_array($w) ? (int) ($w['weight'] ?? 0) : (int) $w);
                                @endphp
                                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                                    <div class="flex items-center justify-between mb-3">
                                        <div>
                                            <h3 class="font-semibold text-sm uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                                                {{ __('Weighted Score Components') }}
                                            </h3>
                                            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                                {{ __('Enable or disable individual components and adjust their point weights. Total score normalizes to 0–100.') }}
                                            </p>
                                        </div>
                                        <span class="text-xs font-semibold px-2.5 py-1 rounded-full {{ $totalWeightSum === 100 ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200' }}">
                                            {{ __('Active Weight Sum') }}: {{ $totalWeightSum }} pts
                                        </span>
                                    </div>

                                    <div class="overflow-x-auto" x-data="{ bookValueExpanded: true }">
                                        <table class="da-table text-sm">
                                            <thead>
                                                <tr>
                                                    <th class="w-16 text-center">{{ __('Active') }}</th>
                                                    <th>{{ __('Score Component') }}</th>
                                                    <th class="w-40 text-right">{{ __('Weight (Points)') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @php
                                                    $components = [
                                                        'spike_rarity' => 'Spike rarity',
                                                        'base_duration' => 'Base duration',
                                                        'range_compression' => 'Range compression',
                                                        'atr_contraction' => 'ATR contraction',
                                                        'volume_dry_up' => 'Volume dry-up',
                                                        'breakout_distance' => 'Breakout distance',
                                                        'ma_alignment' => 'MA alignment',
                                                        'relative_strength' => 'Relative strength',
                                                        'earnings_acceleration' => 'Earnings acceleration',
                                                        'sales_acceleration' => 'Sales acceleration',
                                                        'operating_margin_expansion' => 'Operating margin expansion',
                                                        'fcf_margin_expansion' => 'FCF margin expansion',
                                                        'book_value' => 'Book Value',
                                                        'management_quality' => 'Management Quality Score',
                                                    ];
                                                @endphp

                                                @foreach ($components as $cKey => $cLabel)
                                                    <tr wire:key="type-weight-row-{{ $selectedConfigSetupType }}-{{ $cKey }}">
                                                        <td class="text-center">
                                                            <input type="checkbox"
                                                                   wire:key="type-weight-enabled-{{ $selectedConfigSetupType }}-{{ $cKey }}"
                                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.score_weights.{{ $cKey }}.enabled"
                                                                   class="rounded border-zinc-300 text-sky-600 focus:ring-sky-500 size-4">
                                                        </td>
                                                        <td class="font-medium">
                                                            @if ($cKey === 'book_value')
                                                                <button type="button"
                                                                        x-on:click="bookValueExpanded = !bookValueExpanded"
                                                                        class="inline-flex items-center gap-1.5 text-left font-medium hover:text-sky-600 dark:hover:text-sky-400">
                                                                    <span>{{ __($cLabel) }}</span>
                                                                    <span class="text-xs text-zinc-400" x-text="bookValueExpanded ? '▾' : '▸'"></span>
                                                                </button>
                                                            @elseif ($cKey === 'management_quality')
                                                                <span title="{{ __('Refreshed periodically from local financial and earnings data, then reused across setup scoring runs.') }}">{{ __($cLabel) }} <span class="text-zinc-400" aria-hidden="true">ⓘ</span></span>
                                                            @else
                                                                {{ __($cLabel) }}
                                                            @endif
                                                        </td>
                                                        <td class="text-right">
                                                            <input type="number"
                                                                   step="1"
                                                                   min="0"
                                                                   max="100"
                                                                   wire:key="type-weight-val-{{ $selectedConfigSetupType }}-{{ $cKey }}"
                                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.score_weights.{{ $cKey }}.weight"
                                                                   class="da-input text-right py-1 w-28 inline-block">
                                                        </td>
                                                    </tr>
                                                    @if ($cKey === 'book_value')
                                                        <tr wire:key="type-weight-book-value-params-{{ $selectedConfigSetupType }}"
                                                            x-show="bookValueExpanded"
                                                            class="bg-zinc-50/70 dark:bg-zinc-900/40">
                                                            <td></td>
                                                            <td colspan="2" class="py-2.5 pl-4 pr-3">
                                                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 max-w-md">
                                                                    <div>
                                                                        <label class="da-label text-xs">{{ __('Exceptional P/B Ratio') }} <span class="text-[10px] font-normal text-zinc-400">(75%)</span></label>
                                                                        <input type="number"
                                                                               step="0.01"
                                                                               min="0.01"
                                                                               wire:key="type-bv-exceptional-{{ $selectedConfigSetupType }}"
                                                                               wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.EXCEPTIONAL_BOOK_VALUE"
                                                                               class="da-input py-1 text-xs">
                                                                    </div>
                                                                    <div>
                                                                        <label class="da-label text-xs">{{ __('Amazing P/B Ratio') }} <span class="text-[10px] font-normal text-zinc-400">(100%)</span></label>
                                                                        <input type="number"
                                                                               step="0.01"
                                                                               min="0.01"
                                                                               wire:key="type-bv-amazing-{{ $selectedConfigSetupType }}"
                                                                               wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.AMAZING_BOOK_VALUE"
                                                                               class="da-input py-1 text-xs">
                                                                    </div>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    @endif
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                                    <label class="da-label" for="minimum-management-score">{{ __('Minimum Management Quality Score') }}</label>
                                    <input id="minimum-management-score"
                                           type="number"
                                           min="0"
                                           max="100"
                                           step="1"
                                           wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.minimum_management_score"
                                           class="da-input max-w-xs">
                                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ __('Use 0 for no minimum. An unavailable or insufficient-coverage score never satisfies a positive threshold. This score is refreshed periodically and reused between setup scoring runs.') }}</p>
                                </div>

                                {{-- Operating Margin Expansion Thresholds --}}
                                @php
                                    $omeThresholds = $configState['setup_types'][$selectedConfigSetupType]['operating_margin_expansion_thresholds'] ?? [];
                                @endphp
                                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800 space-y-3">
                                    <div>
                                        <h3 class="font-semibold text-sm uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                                            {{ __('Operating Margin Expansion Thresholds') }}
                                        </h3>
                                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                            {{ __('Basis-point thresholds used to interpolate the Operating Margin Expansion (TTM YoY) score. Must increase strictly (25 < 50 < 75 < 100).') }}
                                        </p>
                                    </div>
                                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                        <div>
                                            <label class="da-label">{{ __('25-point threshold (bps)') }}</label>
                                            <input type="number" step="1" min="1"
                                                   wire:key="type-ome-t25-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.operating_margin_expansion_thresholds.threshold_25"
                                                   class="da-input">
                                            <p class="text-[11px] text-zinc-500 mt-1">
                                                {{ number_format((float) ($omeThresholds['threshold_25'] ?? 0) / 100, 1) }} {{ __('pts') }}
                                            </p>
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('50-point threshold (bps)') }}</label>
                                            <input type="number" step="1" min="1"
                                                   wire:key="type-ome-t50-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.operating_margin_expansion_thresholds.threshold_50"
                                                   class="da-input">
                                            <p class="text-[11px] text-zinc-500 mt-1">
                                                {{ number_format((float) ($omeThresholds['threshold_50'] ?? 0) / 100, 1) }} {{ __('pts') }}
                                            </p>
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('75-point threshold (bps)') }}</label>
                                            <input type="number" step="1" min="1"
                                                   wire:key="type-ome-t75-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.operating_margin_expansion_thresholds.threshold_75"
                                                   class="da-input">
                                            <p class="text-[11px] text-zinc-500 mt-1">
                                                {{ number_format((float) ($omeThresholds['threshold_75'] ?? 0) / 100, 1) }} {{ __('pts') }}
                                            </p>
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('100-point threshold (bps)') }}</label>
                                            <input type="number" step="1" min="1"
                                                   wire:key="type-ome-t100-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.operating_margin_expansion_thresholds.threshold_100"
                                                   class="da-input">
                                            <p class="text-[11px] text-zinc-500 mt-1">
                                                {{ number_format((float) ($omeThresholds['threshold_100'] ?? 0) / 100, 1) }} {{ __('pts') }}
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                {{-- FCF Margin Expansion Thresholds --}}
                                @php
                                    $fcfThresholds = $configState['setup_types'][$selectedConfigSetupType]['fcf_margin_expansion_thresholds'] ?? [];
                                @endphp
                                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800 space-y-3">
                                    <div>
                                        <h3 class="font-semibold text-sm uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                                            {{ __('FCF Margin Expansion Thresholds') }}
                                        </h3>
                                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                            {{ __('Basis-point thresholds used to interpolate the Free Cash Flow Margin Expansion (TTM YoY) score. Must increase strictly (25 < 50 < 75 < 100).') }}
                                        </p>
                                    </div>
                                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                        <div>
                                            <label class="da-label">{{ __('25-point threshold (bps)') }}</label>
                                            <input type="number" step="1" min="1"
                                                   wire:key="type-fcf-t25-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.fcf_margin_expansion_thresholds.threshold_25"
                                                   class="da-input">
                                            <p class="text-[11px] text-zinc-500 mt-1">
                                                {{ number_format((float) ($fcfThresholds['threshold_25'] ?? 0) / 100, 1) }} {{ __('pts') }}
                                            </p>
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('50-point threshold (bps)') }}</label>
                                            <input type="number" step="1" min="1"
                                                   wire:key="type-fcf-t50-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.fcf_margin_expansion_thresholds.threshold_50"
                                                   class="da-input">
                                            <p class="text-[11px] text-zinc-500 mt-1">
                                                {{ number_format((float) ($fcfThresholds['threshold_50'] ?? 0) / 100, 1) }} {{ __('pts') }}
                                            </p>
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('75-point threshold (bps)') }}</label>
                                            <input type="number" step="1" min="1"
                                                   wire:key="type-fcf-t75-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.fcf_margin_expansion_thresholds.threshold_75"
                                                   class="da-input">
                                            <p class="text-[11px] text-zinc-500 mt-1">
                                                {{ number_format((float) ($fcfThresholds['threshold_75'] ?? 0) / 100, 1) }} {{ __('pts') }}
                                            </p>
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('100-point threshold (bps)') }}</label>
                                            <input type="number" step="1" min="1"
                                                   wire:key="type-fcf-t100-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.fcf_margin_expansion_thresholds.threshold_100"
                                                   class="da-input">
                                            <p class="text-[11px] text-zinc-500 mt-1">
                                                {{ number_format((float) ($fcfThresholds['threshold_100'] ?? 0) / 100, 1) }} {{ __('pts') }}
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                {{-- Growth Synergy Bonus --}}
                                @php
                                    $growthSynergyBonus = $configState['setup_types'][$selectedConfigSetupType]['growth_synergy_bonus'] ?? [];
                                @endphp
                                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800 space-y-3">
                                    <div>
                                        <h3 class="font-semibold text-sm uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                                            {{ __('Growth Synergy Bonus') }}
                                        </h3>
                                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                            {{ __('Small bonus, added on top of the normal setup score, rewarding Sales Acceleration + Operating Margin Expansion + FCF Margin Expansion confirming each other. Disabled by default.') }}
                                        </p>
                                    </div>
                                    <label class="inline-flex items-center gap-2 text-sm font-medium">
                                        <input type="checkbox"
                                               wire:key="type-gsb-enabled-{{ $selectedConfigSetupType }}"
                                               wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.growth_synergy_bonus.enabled"
                                               class="rounded border-zinc-300 text-sky-600 focus:ring-sky-500 size-4">
                                        {{ __('Enable Growth Synergy Bonus') }}
                                    </label>
                                    <div class="grid grid-cols-2 sm:grid-cols-6 gap-3">
                                        <div>
                                            <label class="da-label">{{ __('Row border color') }}</label>
                                            <input type="text"
                                                   wire:key="type-gsb-color-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.growth_synergy_bonus.color"
                                                   placeholder="lightgreen"
                                                   class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Maximum bonus points') }}</label>
                                            <input type="number" step="1" min="0"
                                                   wire:key="type-gsb-max-points-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.growth_synergy_bonus.max_points"
                                                   class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Minimum Sales YoY (%)') }}</label>
                                            <input type="number" step="1" min="0"
                                                   wire:key="type-gsb-min-sales-yoy-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.growth_synergy_bonus.min_sales_yoy"
                                                   class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Medium metric threshold') }}</label>
                                            <input type="number" step="1" min="0" max="100"
                                                   wire:key="type-gsb-medium-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.growth_synergy_bonus.medium_threshold"
                                                   class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Strong metric threshold') }}</label>
                                            <input type="number" step="1" min="0" max="100"
                                                   wire:key="type-gsb-strong-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.growth_synergy_bonus.strong_threshold"
                                                   class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Exceptional threshold') }}</label>
                                            <input type="number" step="1" min="0" max="100"
                                                   wire:key="type-gsb-exceptional-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.growth_synergy_bonus.exceptional_threshold"
                                                   class="da-input">
                                        </div>
                                    </div>
                                </div>

                                {{-- Ignition / Early Accumulation Bonus --}}
                                @php
                                    $ignitionBonus = $configState['setup_types'][$selectedConfigSetupType]['ignition_bonus'] ?? [];
                                @endphp
                                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800 space-y-3">
                                    <div>
                                        <h3 class="font-semibold text-sm uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                                            {{ __('Ignition / Early Accumulation Bonus') }}
                                        </h3>
                                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                            {{ __('Base duration, volume dry-up, RVOL, and price gain thresholds determine ignition quality (either >=2.2x RVOL and >=12% price gain, or >=3.0x RVOL and >=8% price gain). Full bonus remains through the configured early gain, progressively decays thereafter, and reaches zero at the configured late/extended threshold. Set Bonus Points to 0 to disable.') }}
                                        </p>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                                        <div>
                                            <label class="da-label">{{ __('Row background color') }}</label>
                                            <input type="text"
                                                   wire:key="type-ign-color-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.ignition_bonus.color"
                                                   placeholder="yellow"
                                                   class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Bonus points') }}</label>
                                            <input type="number" step="1" min="0"
                                                   wire:key="type-ign-bonus-points-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.ignition_bonus.bonus_points"
                                                   class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Minimum base duration (days)') }}</label>
                                            <input type="number" step="1" min="1"
                                                   wire:key="type-ign-min-base-days-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.ignition_bonus.min_base_days"
                                                   class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Minimum volume dry-up (%)') }}</label>
                                            <input type="number" step="0.1" min="0" max="100"
                                                   wire:key="type-ign-min-vol-dry-up-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.ignition_bonus.min_volume_dry_up_pct"
                                                   class="da-input">
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
                                        <div>
                                            <label class="da-label">{{ __('Full bonus through post-ignition gain (%)') }}</label>
                                            <input type="number" step="0.1" min="0"
                                                   wire:key="type-ign-full-bonus-gain-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.ignition_bonus.full_bonus_max_post_gain_pct"
                                                   class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Zero bonus at post-ignition gain (%)') }}</label>
                                            <input type="number" step="0.1" min="0"
                                                   wire:key="type-ign-zero-bonus-gain-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.ignition_bonus.zero_bonus_post_gain_pct"
                                                   class="da-input">
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
                                        <div class="rounded-lg border border-zinc-200/80 p-3 dark:border-zinc-800/80 bg-zinc-50/50 dark:bg-zinc-900/40 space-y-2">
                                            <h4 class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">{{ __('Price-led ignition') }}</h4>
                                            <div class="grid grid-cols-2 gap-2">
                                                <div>
                                                    <label class="da-label">{{ __('Min relative vol (x)') }}</label>
                                                    <input type="number" step="0.1" min="0.1"
                                                           wire:key="type-ign-price-led-rvol-{{ $selectedConfigSetupType }}"
                                                           wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.ignition_bonus.price_led_min_relative_volume"
                                                           class="da-input">
                                                </div>
                                                <div>
                                                    <label class="da-label">{{ __('Min price gain (%)') }}</label>
                                                    <input type="number" step="0.1" min="0"
                                                           wire:key="type-ign-price-led-price-{{ $selectedConfigSetupType }}"
                                                           wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.ignition_bonus.price_led_min_price_change_pct"
                                                           class="da-input">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="rounded-lg border border-zinc-200/80 p-3 dark:border-zinc-800/80 bg-zinc-50/50 dark:bg-zinc-900/40 space-y-2">
                                            <h4 class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">{{ __('Volume-led ignition') }}</h4>
                                            <div class="grid grid-cols-2 gap-2">
                                                <div>
                                                    <label class="da-label">{{ __('Min relative vol (x)') }}</label>
                                                    <input type="number" step="0.1" min="0.1"
                                                           wire:key="type-ign-vol-led-rvol-{{ $selectedConfigSetupType }}"
                                                           wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.ignition_bonus.volume_led_min_relative_volume"
                                                           class="da-input">
                                                </div>
                                                <div>
                                                    <label class="da-label">{{ __('Min price gain (%)') }}</label>
                                                    <input type="number" step="0.1" min="0"
                                                           wire:key="type-ign-vol-led-price-{{ $selectedConfigSetupType }}"
                                                           wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.ignition_bonus.volume_led_min_price_change_pct"
                                                           class="da-input">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Per-Setup Market Cap Range --}}
                                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800 space-y-3">
                                    <div>
                                        <h3 class="font-semibold text-sm uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                                            {{ __('Market Cap Range') }}
                                        </h3>
                                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                            {{ __('Only stocks whose market cap falls within this inclusive range are eligible for this setup type. Independent from other setup types.') }}
                                        </p>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label class="da-label">{{ __('Minimum Market Cap ($)') }}</label>
                                            <input type="number" step="1" min="0"
                                                   wire:key="type-min-mcap-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.min_market_cap"
                                                   class="da-input">
                                        </div>
                                        <div>
                                            <label class="da-label">{{ __('Maximum Market Cap ($)') }}</label>
                                            <input type="number" step="1" min="1"
                                                   wire:key="type-max-mcap-{{ $selectedConfigSetupType }}"
                                                   wire:model="configState.setup_types.{{ $selectedConfigSetupType }}.max_market_cap"
                                                   class="da-input">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @else
                            {{-- Scanner & Global Filters --}}
                            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800 space-y-4">
                                <h3 class="font-semibold text-sm uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                                    {{ __('Scanner Controls & UI Defaults') }}
                                </h3>

                                <div class="flex items-center gap-3">
                                    <label class="inline-flex items-center gap-2 text-sm font-medium">
                                        <input type="checkbox"
                                               wire:model="configState.scanner_enabled"
                                               class="rounded border-zinc-300 text-sky-600 focus:ring-sky-500 size-4">
                                        {{ __('Scanner Enabled (BUY_SETUP_SCANNER_ENABLED)') }}
                                    </label>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <div>
                                        <label class="da-label">{{ __('Min Setup Score (UI Default Filter)') }}</label>
                                        <input type="number" step="1" wire:model="configState.min_setup_score" class="da-input">
                                    </div>
                                    <div>
                                        <label class="da-label">{{ __('Notify Min Setup Score') }}</label>
                                        <input type="number" step="1" wire:model="configState.notify_min_setup_score" class="da-input">
                                    </div>
                                    <div>
                                        <label class="da-label">{{ __('Min Heartbeat Score') }}</label>
                                        <input type="number" step="1" wire:model="configState.min_heartbeat_score" class="da-input">
                                    </div>
                                </div>

                                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ __('Global fallback market-cap range, used only when a setup type does not define its own Minimum/Maximum Market Cap (see the per-setup type tabs above).') }}
                                </p>
                                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                                    <div>
                                        <label class="da-label">{{ __('Min Market Cap ($)') }}</label>
                                        <input type="number" step="1" wire:model="configState.min_market_cap" class="da-input">
                                    </div>
                                    <div>
                                        <label class="da-label">{{ __('Max Market Cap ($)') }}</label>
                                        <input type="number" step="1" wire:model="configState.max_market_cap" class="da-input">
                                    </div>
                                    <div>
                                        <label class="da-label">{{ __('Max Symbols Per Run') }}</label>
                                        <input type="number" step="1" wire:model="configState.max_symbols" class="da-input">
                                    </div>
                                    <div>
                                        <label class="da-label">{{ __('History Lookback (Days)') }}</label>
                                        <input type="number" step="1" wire:model="configState.history_lookback_days" class="da-input">
                                    </div>
                                </div>

                                <div>
                                    <label class="da-label">{{ __('Exchanges (Comma-separated)') }}</label>
                                    <input type="text" wire:model="configState.exchanges_text" class="da-input" placeholder="NYSE, NASDAQ, TSX, TSXV, AMEX, OTC">
                                </div>

                                <div>
                                    <label class="da-label">{{ __('Benchmark Symbols (Comma-separated)') }}</label>
                                    <input type="text" wire:model="configState.benchmark_symbols_text" class="da-input" placeholder="SPY, IWM">
                                </div>

                                <div>
                                    <label class="da-label">{{ __('Notification Email') }}</label>
                                    <input type="email" wire:model="configState.notification_email" class="da-input" placeholder="j@7pro.ca">
                                </div>
                            </div>
                        @endif
                    </div>

                    {{-- Modal Footer Actions --}}
                    <div class="flex items-center justify-between border-t border-zinc-200 bg-zinc-50 px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900/80">
                        <button type="button"
                                wire:click="resetConfigToDefaults"
                                wire:confirm="Are you sure you want to reset all buy setup configurations to default values?"
                                class="da-btn-secondary text-xs text-rose-600 dark:text-rose-400">
                            {{ __('Reset to Defaults') }}
                        </button>

                        <div class="flex items-center gap-2">
                            <button type="button" wire:click="closeConfigModal" class="da-btn-secondary">
                                {{ __('Cancel') }}
                            </button>
                            <button type="button" wire:click="saveConfig" class="da-btn-primary">
                                {{ __('Save Configuration') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
