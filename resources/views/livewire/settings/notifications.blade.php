<?php

use App\Models\NotificationOptOut;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component {
    public bool $email_eps_surprise_digest = true;
    public bool $notify_eps_revisions = true;
    public bool $email_setup_scoring_digest = false;
    public bool $notify_watchlist_alerts = true;

    public function mount(): void
    {
        $user = Auth::user();
        $this->email_eps_surprise_digest = (bool) ($user->email_eps_surprise_digest && $user->notify_eps_earnings)
            && ! NotificationOptOut::isOptedOut($user->email, NotificationOptOut::TYPE_EARNINGS);
        $this->notify_eps_revisions = (bool) $user->notify_eps_revisions
            && ! NotificationOptOut::isOptedOut($user->email, NotificationOptOut::TYPE_REVISION);
        $this->email_setup_scoring_digest = (bool) ($user->email_setup_scoring_digest && $user->notify_stock_buy_setup)
            && ! NotificationOptOut::isOptedOut($user->email, NotificationOptOut::TYPE_BUY_SETUP);
        $this->notify_watchlist_alerts = (bool) $user->notify_watchlist_alerts
            && ! NotificationOptOut::isOptedOut($user->email, NotificationOptOut::TYPE_WATCHLIST);
    }

    public function savePreferences(): void
    {
        $user = Auth::user();
        $availableTypes = $user->availableNotificationTypes();
        $properties = [
            NotificationOptOut::TYPE_EARNINGS => 'email_eps_surprise_digest',
            NotificationOptOut::TYPE_REVISION => 'notify_eps_revisions',
            NotificationOptOut::TYPE_BUY_SETUP => 'email_setup_scoring_digest',
            NotificationOptOut::TYPE_WATCHLIST => 'notify_watchlist_alerts',
        ];

        $rules = [];
        foreach ($availableTypes as $type) {
            $rules[$properties[$type]] = ['required', 'boolean'];
        }
        if ($rules !== []) {
            $this->validate($rules);
        }

        foreach ($availableTypes as $type) {
            $user->setNotificationPreference($type, (bool) $this->{$properties[$type]});
        }

        $this->dispatch('notification-preferences-updated');
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-settings.layout :heading="__('Manage notifications')" :subheading="__('Choose which DuoAsset email notifications you receive.')">
        <form wire:submit="savePreferences" class="my-6 w-full space-y-6" data-testid="notification-preferences-form">
            @php($availableTypes = auth()->user()->availableNotificationTypes())

            @if (in_array(\App\Models\NotificationOptOut::TYPE_EARNINGS, $availableTypes, true))
                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" wire:model="email_eps_surprise_digest" class="mt-0.5 rounded border-zinc-300" data-testid="notification-eps-surprises" />
                    <div>
                        <span class="font-medium block">{{ __('EPS Surprise Digest') }}</span>
                        <span class="text-xs text-zinc-500 block">{{ __('Receive EPS surprise notifications and a personalized digest of results.') }}</span>
                        @if (auth()->user()->isGuest())
                            <span class="text-xs text-indigo-600 dark:text-indigo-400 block">{{ __('Guest previews include only a small selection of EPS results.') }}</span>
                        @endif
                    </div>
                </label>
            @endif

            @if (in_array(\App\Models\NotificationOptOut::TYPE_REVISION, $availableTypes, true))
                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" wire:model="notify_eps_revisions" class="mt-0.5 rounded border-zinc-300" data-testid="notification-eps-revisions" />
                    <div>
                        <span class="font-medium block">{{ __('EPS Target Revision Alerts') }}</span>
                        <span class="text-xs text-zinc-500 block">{{ __('Receive alerts when analyst EPS targets are raised or cut.') }}</span>
                    </div>
                </label>
            @endif

            @if (in_array(\App\Models\NotificationOptOut::TYPE_BUY_SETUP, $availableTypes, true))
                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" wire:model="email_setup_scoring_digest" class="mt-0.5 rounded border-zinc-300" data-testid="notification-setup-scoring" />
                    <div>
                        <span class="font-medium block">{{ __('Setup Scoring Digest') }}</span>
                        <span class="text-xs text-zinc-500 block">{{ __('Receive summaries of setup score improvements, drops and significant scoring notices.') }}</span>
                    </div>
                </label>
            @endif

            @if (in_array(\App\Models\NotificationOptOut::TYPE_WATCHLIST, $availableTypes, true))
                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" wire:model="notify_watchlist_alerts" class="mt-0.5 rounded border-zinc-300" data-testid="notification-watchlist-alerts" />
                    <div>
                        <span class="font-medium block">{{ __('Watchlist Alerts') }}</span>
                        <span class="text-xs text-zinc-500 block">{{ __('Receive alerts when a rule on a watched stock is triggered.') }}</span>
                    </div>
                </label>
            @endif

            @if ($availableTypes === [])
                <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Your current role has no stock notification types available.') }}</p>
            @endif

            @error('email_eps_surprise_digest') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            @error('notify_eps_revisions') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            @error('email_setup_scoring_digest') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            @error('notify_watchlist_alerts') <p class="text-sm text-red-600">{{ $message }}</p> @enderror

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit">{{ __('Save preferences') }}</flux:button>
                <x-action-message class="me-3" on="notification-preferences-updated">
                    {{ __('Saved.') }}
                </x-action-message>
            </div>
        </form>
    </x-settings.layout>
</section>