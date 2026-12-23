<?php

use App\Models\NotificationOptOut;
use App\Models\User;
use App\Notifications\EpsSurpriseDigestNotification;
use App\Notifications\SetupScoringDigestNotification;
use App\Services\Notifications\GuestEpsDigestPreview;
use Livewire\Volt\Volt;

test('notification preferences require an authenticated session and expose only role-available types', function () {
    $this->get(route('settings.notifications'))->assertRedirect(route('login'));

    $guest = User::factory()->guest()->create();
    $this->actingAs($guest)
        ->get(route('settings.notifications'))
        ->assertOk()
        ->assertSee('EPS Surprise Digest')
        ->assertDontSee('EPS Target Revision Alerts')
        ->assertDontSee('Setup Scoring Digest')
        ->assertDontSee('Watchlist Alerts');

    $component = Volt::test('settings.notifications')
        ->set('email_eps_surprise_digest', false)
        ->call('savePreferences')
        ->assertHasNoErrors();

    expect($guest->fresh()->email_eps_surprise_digest)->toBeFalse()
        ->and($guest->fresh()->notify_eps_earnings)->toBeFalse();

    Volt::test('settings.notifications')
        ->set('email_eps_surprise_digest', true)
        ->call('savePreferences')
        ->assertHasNoErrors();

    expect($guest->fresh()->email_eps_surprise_digest)->toBeTrue()
        ->and($guest->fresh()->notify_eps_earnings)->toBeTrue()
        ->and(NotificationOptOut::isOptedOut($guest->email, NotificationOptOut::TYPE_EARNINGS))->toBeFalse();
});

test('stock subscribers can manage the notification types available to their role', function () {
    $subscriber = User::factory()->equities()->create();

    $this->actingAs($subscriber)
        ->get(route('settings.notifications'))
        ->assertOk()
        ->assertSee('EPS Surprise Digest')
        ->assertSee('EPS Target Revision Alerts')
        ->assertSee('Setup Scoring Digest')
        ->assertSee('Watchlist Alerts');

    Volt::test('settings.notifications')
        ->set('notify_eps_revisions', false)
        ->set('notify_watchlist_alerts', false)
        ->call('savePreferences')
        ->assertHasNoErrors();

    expect($subscriber->fresh()->notify_eps_revisions)->toBeFalse()
        ->and($subscriber->fresh()->notify_watchlist_alerts)->toBeFalse();

    Volt::test('settings.notifications')
        ->set('notify_eps_revisions', true)
        ->set('notify_watchlist_alerts', true)
        ->call('savePreferences')
        ->assertHasNoErrors();

    expect($subscriber->fresh()->notify_eps_revisions)->toBeTrue()
        ->and($subscriber->fresh()->notify_watchlist_alerts)->toBeTrue()
        ->and(NotificationOptOut::where('email', $subscriber->email)
            ->where('item_type', NotificationOptOut::TYPE_WATCHLIST)
            ->value('opted_out_at'))->toBeNull();
});

test('digest notifications link to the authenticated notification preferences page', function () {
    $user = User::factory()->equities()->create();
    $epsViewData = (new EpsSurpriseDigestNotification([]))->buildViewData($user);
    $setupViewData = (new SetupScoringDigestNotification([]))->buildViewData($user);

    expect($epsViewData['managePreferencesUrl'])->toBe(route('settings.notifications'))
        ->and($setupViewData['managePreferencesUrl'])->toBe(route('settings.notifications'));
});

test('guest EPS preview is capped at three market results and omits subscriber-only sections', function () {
    $results = collect(range(1, 5))->map(fn (int $number) => ['symbol' => 'SYM'.$number])->all();
    $digest = (new GuestEpsDigestPreview)->limit([
        'market_surprises' => $results,
        'market_misses' => [['symbol' => 'MISS1'], ['symbol' => 'MISS2']],
        'watchlist_surprises' => [['symbol' => 'WATCH1']],
        'watchlist_misses' => [['symbol' => 'WATCH2']],
        'top_scores' => [['symbol' => 'TOP1']],
        'has_watchlist' => true,
        'summary_counts' => ['market_surprises_total' => 5, 'market_misses_total' => 2],
    ]);

    expect(count($digest['market_surprises']) + count($digest['market_misses']))->toBe(3)
        ->and($digest['watchlist_surprises'])->toBeEmpty()
        ->and($digest['watchlist_misses'])->toBeEmpty()
        ->and($digest['top_scores'])->toBeEmpty()
        ->and($digest['has_watchlist'])->toBeFalse()
        ->and($digest['is_guest_preview'])->toBeTrue();
});
