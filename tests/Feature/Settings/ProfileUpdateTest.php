<?php

use App\Models\User;
use App\Notifications\TwoFactorAuthenticationCode;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;

test('profile page is displayed', function () {
    $this->actingAs($user = User::factory()->create());

    $this->get('/settings/profile')->assertOk();
});

test('unverified account stays unactivated when profile information is updated', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user);

    $response = Volt::test('settings.profile')
        ->set('name', 'Test User')
        ->set('email', 'test@example.com')
        ->call('updateProfileInformation');

    $response->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toEqual('Test User');
    expect($user->email)->toEqual('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('changing email preserves activation and allows login with the new address', function () {
    Notification::fake();

    $verifiedAt = now()->subYears(5)->startOfSecond();
    $user = User::factory()->create(['email_verified_at' => $verifiedAt]);

    $this->actingAs($user);

    $response = Volt::test('settings.profile')
        ->set('name', $user->name)
        ->set('email', 'updated@example.com')
        ->call('updateProfileInformation');

    $response->assertHasNoErrors();

    $user->refresh();
    expect($user->email)->toEqual('updated@example.com');
    expect($user->email_verified_at->timestamp)->toEqual($verifiedAt->timestamp);

    $this->post('/logout');
    $this->assertGuest();

    $loginResponse = Volt::test('auth.login')
        ->set('email', 'updated@example.com')
        ->set('password', 'password')
        ->call('login');

    $loginResponse
        ->assertHasNoErrors()
        ->assertRedirect(route('two-factor.challenge', absolute: false));

    $this->assertGuest();
    $this->assertEquals($user->id, session('login.id'));
    Notification::assertSentTo($user, TwoFactorAuthenticationCode::class);
});

test('email verification status is unchanged when email address is unchanged', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Volt::test('settings.profile')
        ->set('name', 'Test User')
        ->set('email', $user->email)
        ->call('updateProfileInformation');

    $response->assertHasNoErrors();

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Volt::test('settings.delete-user-form')
        ->set('password', 'password')
        ->call('deleteUser');

    $response
        ->assertHasNoErrors()
        ->assertRedirect('/');

    expect($user->fresh())->toBeNull();
    expect(auth()->check())->toBeFalse();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Volt::test('settings.delete-user-form')
        ->set('password', 'wrong-password')
        ->call('deleteUser');

    $response->assertHasErrors(['password']);

    expect($user->fresh())->not->toBeNull();
});
