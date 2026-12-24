<?php

use App\Enums\UserRole;
use App\Livewire\Admin\Configuration;
use App\Livewire\Admin\ManageAccounts;
use App\Models\Currency;
use App\Models\User;
use App\Models\Watchlist;
use App\Notifications\TwoFactorAuthenticationCode;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Livewire\Volt\Volt;

beforeEach(function () {
    // Seed CAD currency which layout/widgets depend on
    Currency::factory()->create([
        'currency_code' => 'CAD',
        'name' => 'Canadian Dollar',
        'symbol' => '$',
        'scale' => 2,
        'display_scale' => 2,
        'type' => 'fiat',
        'is_active' => true,
    ]);
});

/*
|--------------------------------------------------------------------------
| Admin Authorization & Route Gating
|--------------------------------------------------------------------------
*/

test('unauthenticated users are redirected to login when accessing admin routes', function () {
    $this->get(route('admin.config'))->assertRedirect(route('login'));
    $this->get(route('admin.accounts'))->assertRedirect(route('login'));
});

test('non-administrator roles receive 403 forbidden when accessing admin routes', function () {
    $roles = [
        UserRole::GUEST,
        UserRole::EQUITIES,
        UserRole::CRYPTO,
        UserRole::FULL_SUBSCRIPTION,
    ];

    foreach ($roles as $role) {
        $user = User::factory()->create([
            'role' => $role,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('admin.config'))
            ->assertStatus(403);

        $this->actingAs($user)
            ->get(route('admin.accounts'))
            ->assertStatus(403);
    }
});

test('administrator can access admin configuration and manage accounts routes', function () {
    $admin = User::factory()->administrator()->create();

    $this->actingAs($admin)
        ->get(route('admin.config'))
        ->assertOk()
        ->assertSee('Admin Configuration')
        ->assertSee('Manage Accounts');

    $this->actingAs($admin)
        ->get(route('admin.accounts'))
        ->assertOk()
        ->assertSee('Manage Accounts');
});

/*
|--------------------------------------------------------------------------
| Manage Accounts Livewire Component
|--------------------------------------------------------------------------
*/

test('manage accounts lists accounts and filters by role and search query', function () {
    $admin = User::factory()->administrator()->create(['name' => 'Super Admin', 'email' => 'admin@domain.com']);
    $user1 = User::factory()->equities()->create(['name' => 'Alice Equity', 'email' => 'alice@domain.com']);
    $user2 = User::factory()->crypto()->create(['name' => 'Bob Crypto', 'email' => 'bob@domain.com']);

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->assertSee('Super Admin')
        ->assertSee('Alice Equity')
        ->assertSee('Bob Crypto')
        // Filter by role
        ->set('filterRole', 'crypto')
        ->assertSee('Bob Crypto')
        ->assertDontSee('Alice Equity')
        // Search by query
        ->set('filterRole', '')
        ->set('search', 'Alice')
        ->assertSee('Alice Equity')
        ->assertDontSee('Bob Crypto');
});

test('admin can activate a locked out account and the user can start two-factor login', function () {
    Event::fake([Verified::class]);
    Notification::fake();
    Log::spy();

    $admin = User::factory()->administrator()->create();
    $target = User::factory()->unverified()->crypto()->create([
        'name' => 'Duncan Example',
        'email' => 'duncan@example.com',
        'email_eps_surprise_digest' => false,
    ]);

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->assertSee('Not activated')
        ->assertSeeHtml('data-testid="btn-activate-account-'.$target->id.'"')
        ->assertSee('Activating verifies the email address')
        ->call('activateAccount', $target->id)
        ->assertHasNoErrors();

    $target->refresh();
    expect($target->hasVerifiedEmail())->toBeTrue()
        ->and($target->activation_token)->toBeNull()
        ->and($target->role)->toBe(UserRole::CRYPTO)
        ->and($target->email_eps_surprise_digest)->toBeFalse();

    $this->assertAuthenticatedAs($admin);
    Event::assertDispatched(Verified::class, fn (Verified $event) => $event->user->is($target));
    Log::shouldHaveReceived('info')->once()->with('auth.account_activated_admin', [
        'admin_id' => $admin->id,
        'user_id' => $target->id,
        'email' => $target->email,
    ]);

    $this->post('/logout');
    $this->assertGuest();

    $loginResponse = Volt::test('auth.login')
        ->set('email', $target->email)
        ->set('password', 'password')
        ->call('login');

    $loginResponse
        ->assertHasNoErrors()
        ->assertRedirect(route('two-factor.challenge', absolute: false));

    $this->assertGuest();
    $this->assertEquals($target->id, session('login.id'));
    Notification::assertSentTo($target, TwoFactorAuthenticationCode::class);
});

test('admin activation clears an existing token and does not change an already verified account', function () {
    Event::fake([Verified::class]);

    $admin = User::factory()->administrator()->create();
    $target = User::factory()->unverified()->create();
    $target->forceFill(['activation_token' => hash('sha256', 'existing-token')])->save();

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->call('activateAccount', $target->id)
        ->call('activateAccount', $target->id)
        ->assertHasNoErrors();

    expect($target->fresh()->activation_token)->toBeNull();
    Event::assertDispatched(Verified::class, 1);

    Event::fake([Verified::class]);
    $verifiedAt = now()->subYears(2)->startOfSecond();
    $alreadyActive = User::factory()->create(['email_verified_at' => $verifiedAt]);

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->assertDontSeeHtml('data-testid="btn-activate-account-'.$alreadyActive->id.'"')
        ->call('activateAccount', $alreadyActive->id)
        ->assertHasNoErrors();

    expect($alreadyActive->fresh()->email_verified_at->timestamp)->toBe($verifiedAt->timestamp);
    Event::assertNotDispatched(Verified::class);
});

test('admin cannot activate anonymous or soft-deleted accounts', function () {
    $admin = User::factory()->administrator()->create();
    $anonymous = User::ensureAnonymousUser();
    $deleted = User::factory()->unverified()->create();
    $deleted->delete();

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->call('activateAccount', $anonymous->id)
        ->assertHasErrors(['account'])
        ->call('activateAccount', $deleted->id)
        ->assertHasErrors(['account']);

    expect(User::find($anonymous->id)->hasVerifiedEmail())->toBeFalse()
        ->and(User::withTrashed()->findOrFail($deleted->id)->hasVerifiedEmail())->toBeFalse();
});

test('non-administrators cannot activate accounts', function () {
    $user = User::factory()->guest()->create();
    $target = User::factory()->unverified()->create();

    Livewire::actingAs($user)
        ->test(ManageAccounts::class)
        ->assertForbidden();

    expect($target->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('admin can create account with assigned role and initial credit', function () {
    $admin = User::factory()->administrator()->create();

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->call('openCreateModal')
        ->set('new_name', 'New Trader')
        ->set('new_email', 'trader@example.com')
        ->set('new_password', 'secret12345')
        ->set('new_role', 'equities')
        ->set('new_initial_credit', '50.00')
        ->call('createAccount')
        ->assertHasNoErrors();

    $newUser = User::where('email', 'trader@example.com')->first();
    expect($newUser)->not->toBeNull();
    expect($newUser->name)->toBe('New Trader');
    expect($newUser->role)->toBe(UserRole::EQUITIES);
    expect($newUser->view_mode)->toBe('stocks');
    expect($newUser->credit_balance)->toBe('50.00');
    expect($newUser->credits)->toHaveCount(1);
    expect((float) $newUser->credits->first()->amount)->toBe(50.00);
});

test('admin can update role for an account', function () {
    $admin = User::factory()->administrator()->create();
    $target = User::factory()->guest()->create();

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->call('openRoleModal', $target->id)
        ->set('selectedRole', 'full_subscription')
        ->call('updateRole')
        ->assertHasNoErrors();

    expect($target->fresh()->role)->toBe(UserRole::FULL_SUBSCRIPTION);
});

test('role modal renders checkboxes allowing multiple roles to be selected', function () {
    $admin = User::factory()->administrator()->create();
    $target = User::factory()->guest()->create();

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->call('openRoleModal', $target->id)
        ->assertSeeHtml('data-testid="assign-roles-checkbox-list"')
        ->assertSeeHtml('data-testid="role-checkbox-equities"')
        ->assertSeeHtml('data-testid="role-checkbox-futures"')
        ->assertSeeHtml('data-testid="role-checkbox-crypto"')
        ->assertSeeHtml('data-testid="role-checkbox-full_subscription"')
        ->assertSeeHtml('data-testid="role-checkbox-administrator"')
        ->assertSeeHtml('data-testid="role-checkbox-guest"');
});

test('admin can assign multiple roles including both futures and equities subscribers using checkboxes', function () {
    $admin = User::factory()->administrator()->create();
    $target = User::factory()->guest()->create();

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->call('openRoleModal', $target->id)
        ->set('selectedRoles', [UserRole::EQUITIES->value, UserRole::FUTURES->value])
        ->call('updateRole')
        ->assertHasNoErrors();

    $assigned = $target->fresh()->assignedRoles();
    expect($assigned)->toContain(UserRole::EQUITIES)
        ->and($assigned)->toContain(UserRole::FUTURES)
        ->and($target->fresh()->hasStockAccess())->toBeTrue()
        ->and($target->fresh()->hasFuturesAccess())->toBeTrue()
        ->and($target->fresh()->hasCryptoAccess())->toBeFalse();
});

test('admin can toggle assigned roles using toggleAssignedRole method', function () {
    $admin = User::factory()->administrator()->create();
    $target = User::factory()->guest()->create();

    $component = Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->call('openRoleModal', $target->id)
        ->call('toggleAssignedRole', UserRole::EQUITIES->value)
        ->call('toggleAssignedRole', UserRole::FUTURES->value)
        ->call('updateRole')
        ->assertHasNoErrors();

    $assigned = $target->fresh()->assignedRoles();
    expect($assigned)->toContain(UserRole::EQUITIES)
        ->and($assigned)->toContain(UserRole::FUTURES);
});

test('user with both futures and equities roles applied can toggle context between futures and stocks with appropriate access to each', function () {
    $admin = User::factory()->administrator()->create();
    $target = User::factory()->guest()->create([
        'name' => 'Dual Trader',
        'email' => 'dualtrader@example.com',
    ]);

    // 1. Admin assigns both Equities Subscriber and Futures Subscriber to target user
    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->call('openRoleModal', $target->id)
        ->set('selectedRoles', [UserRole::EQUITIES->value, UserRole::FUTURES->value])
        ->call('updateRole')
        ->assertHasNoErrors();

    $user = $target->fresh();
    expect($user->hasStockAccess())->toBeTrue()
        ->and($user->hasFuturesAccess())->toBeTrue()
        ->and($user->hasCryptoAccess())->toBeFalse()
        ->and($user->canToggleViewMode())->toBeTrue()
        ->and($user->permittedViewModes())->toEqualCanonicalizing(['stocks', 'futures']);

    // 2. User sees perspective switcher with Stocks and Futures options, without Crypto
    Livewire::actingAs($user)
        ->test(\App\Livewire\ViewModeToggle::class)
        ->assertSeeHtml('data-testid="view-mode-stocks"')
        ->assertSeeHtml('data-testid="view-mode-futures"')
        ->assertDontSeeHtml('data-testid="view-mode-crypto"');

    // 3. User switches to Futures perspective
    Livewire::actingAs($user)
        ->test(\App\Livewire\ViewModeToggle::class)
        ->call('setViewMode', 'futures')
        ->assertSet('viewMode', 'futures')
        ->assertDispatched('view-mode-updated');

    expect($user->fresh()->view_mode)->toBe('futures');

    // In Futures context, visiting /dashboard renders Futures Overview
    $this->actingAs($user->fresh())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Futures Overview')
        ->assertSee('data-testid="futures-dashboard"', false);

    // Futures domain route is accessible
    $this->actingAs($user->fresh())
        ->get(route('futures.show', ['symbol' => 'gcusd']))
        ->assertOk();

    // Stocks domain route is also accessible
    $this->actingAs($user->fresh())
        ->get(route('stocks.index'))
        ->assertOk();

    // Crypto domain route is forbidden (403)
    $this->actingAs($user->fresh())
        ->get(route('wallets.index'))
        ->assertForbidden();

    // 4. User toggles context from Futures to Stocks
    Livewire::actingAs($user)
        ->test(\App\Livewire\ViewModeToggle::class)
        ->call('setViewMode', 'stocks')
        ->assertSet('viewMode', 'stocks')
        ->assertDispatched('view-mode-updated');

    expect($user->fresh()->view_mode)->toBe('stocks');

    // In Stocks context, visiting /dashboard renders Stocks Dashboard
    $this->actingAs($user->fresh())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Market Overview')
        ->assertDontSee('Futures Overview');

    // Main navigation contains stock menu items and not crypto menu items
    Livewire::actingAs($user->fresh())
        ->test(\App\Livewire\MainNavigation::class)
        ->assertSee('Stocks')
        ->assertSee('Money Flows')
        ->assertDontSee('Wallets');

    // Stocks domain route is accessible
    $this->actingAs($user->fresh())
        ->get(route('stocks.index'))
        ->assertOk();

    // Futures domain route is still accessible
    $this->actingAs($user->fresh())
        ->get(route('futures.show', ['symbol' => 'siusd']))
        ->assertOk();

    // Attempting to switch to unauthorized crypto perspective is rejected
    Livewire::actingAs($user)
        ->test(\App\Livewire\ViewModeToggle::class)
        ->call('setViewMode', 'crypto')
        ->assertForbidden();
});

test('admin cannot demote their own active account from administrator', function () {
    $admin = User::factory()->administrator()->create();

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->call('openRoleModal', $admin->id)
        ->set('selectedRoles', [UserRole::GUEST->value])
        ->call('updateRole')
        ->assertHasErrors(['selectedRoles']);

    expect($admin->fresh()->role)->toBe(UserRole::ADMINISTRATOR);
});

test('admin can remove role from account resetting it to guest', function () {
    $admin = User::factory()->administrator()->create();
    $target = User::factory()->crypto()->create();

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->call('removeRole', $target->id);

    expect($target->fresh()->role)->toBe(UserRole::GUEST);
    expect($target->fresh()->view_mode)->toBe('stocks');
});

test('admin soft deletes accounts and resets their roles to guest', function () {
    $admin = User::factory()->administrator()->create();
    $target = User::factory()->crypto()->create();

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->call('deleteAccount', $target->id)
        ->assertHasNoErrors();

    expect(User::find($target->id))->toBeNull()
        ->and(User::withTrashed()->findOrFail($target->id)->trashed())->toBeTrue()
        ->and(User::withTrashed()->findOrFail($target->id)->role)->toBe(UserRole::GUEST)
        ->and(User::withTrashed()->findOrFail($target->id)->assignedRoles())->toBe([UserRole::GUEST]);
});

test('admin can soft delete multiple selected accounts and reset each role to guest', function () {
    $admin = User::factory()->administrator()->create();
    $equitiesUser = User::factory()->equities()->create();
    $cryptoUser = User::factory()->crypto()->create();

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->assertSeeHtml('wire:model="selectedAccountIds"')
        ->set('selectedAccountIds', [$equitiesUser->id, $cryptoUser->id])
        ->assertSeeHtml('wire:click="deleteSelectedAccounts"')
        ->call('deleteSelectedAccounts')
        ->assertHasNoErrors();

    foreach ([$equitiesUser, $cryptoUser] as $user) {
        $deleted = User::withTrashed()->findOrFail($user->id);
        expect($deleted->trashed())->toBeTrue()
            ->and($deleted->role)->toBe(UserRole::GUEST);
    }
});

test('bulk account deletion rejects protected users without partially deleting selected accounts', function () {
    $admin = User::factory()->administrator()->create();
    $target = User::factory()->equities()->create();

    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->set('selectedAccountIds', [$target->id, $admin->id])
        ->call('deleteSelectedAccounts')
        ->assertHasErrors(['account']);

    expect(User::find($target->id))->not->toBeNull()
        ->and(User::find($admin->id))->not->toBeNull();
});

test('permanent deletion is limited to already soft deleted accounts and requires explicit confirmation', function () {
    $admin = User::factory()->administrator()->create();
    $activeTarget = User::factory()->guest()->create();
    $deletedTarget = User::factory()->guest()->create();
    $deletedTarget->delete();
    $watchlist = Watchlist::factory()->create(['user_id' => $deletedTarget->id]);

    $component = Livewire::actingAs($admin)->test(ManageAccounts::class)
        ->set('showDeletedAccounts', true);

    $component->assertSeeHtml('wire:confirm="Are you sure you want to permanently delete this account? This cannot be undone."')
        ->call('permanentlyDeleteAccount', $activeTarget->id)
        ->assertHasErrors(['account']);

    expect(User::find($activeTarget->id))->not->toBeNull();

    $component->call('permanentlyDeleteAccount', $deletedTarget->id)
        ->assertHasNoErrors();

    expect(User::withTrashed()->find($deletedTarget->id))->toBeNull()
        ->and(Watchlist::find($watchlist->id))->toBeNull();
});

test('admin can apply credit and debit adjustments to an account', function () {
    $admin = User::factory()->administrator()->create();
    $target = User::factory()->guest()->create(['credit_balance' => 0.00]);

    // Apply positive credit
    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->call('openCreditModal', $target->id)
        ->set('creditAction', 'add')
        ->set('creditAmount', '75.00')
        ->set('creditDescription', 'Promotion credit')
        ->call('applyCredit')
        ->assertHasNoErrors();

    expect($target->fresh()->credit_balance)->toBe('75.00');

    // Apply deduction
    Livewire::actingAs($admin)
        ->test(ManageAccounts::class)
        ->call('openCreditModal', $target->id)
        ->set('creditAction', 'deduct')
        ->set('creditAmount', '25.00')
        ->set('creditDescription', 'Adjustment')
        ->call('applyCredit')
        ->assertHasNoErrors();

    expect($target->fresh()->credit_balance)->toBe('50.00');
    expect($target->fresh()->credits)->toHaveCount(2);
});

/*
|--------------------------------------------------------------------------
| Admin Configuration Component
|--------------------------------------------------------------------------
*/

test('admin configuration renders stats and allows switching to accounts tab', function () {
    $admin = User::factory()->administrator()->create();
    User::factory()->guest()->count(3)->create();
    User::factory()->equities()->count(2)->create();
    $unverified = User::factory()->unverified()->create();

    Livewire::actingAs($admin)
        ->test(Configuration::class)
        ->assertSee('Admin Configuration')
        ->assertSee('System Overview')
        ->assertSee('Account Management')
        ->assertSet('tab', 'overview')
        // Switch tab to accounts
        ->call('setTab', 'accounts')
        ->assertSet('tab', 'accounts')
        ->assertSeeHtml('data-testid="embedded-manage-accounts"')
        ->assertSeeHtml('data-testid="btn-activate-account-'.$unverified->id.'"');
});

/*
|--------------------------------------------------------------------------
| Navigation & UI Links Verification
|--------------------------------------------------------------------------
*/

test('administrator sees admin configuration and manage accounts links in header and dropdown', function () {
    $admin = User::factory()->administrator()->create();

    $response = $this->actingAs($admin)->get(route('dashboard'));

    $response->assertOk();
    $response->assertSee('header-admin-config-button', false);
    $response->assertSee('header-manage-accounts-button', false);
    $response->assertSee('dropdown-admin-config-link', false);
    $response->assertSee('dropdown-manage-accounts-link', false);
    $response->assertSee('sidebar-admin-config-link', false);
    $response->assertSee('sidebar-manage-accounts-link', false);
});

test('non-administrator does not see admin configuration or manage accounts links', function () {
    $guest = User::factory()->guest()->create();

    $response = $this->actingAs($guest)->get(route('dashboard'));

    $response->assertOk();
    $response->assertDontSee('header-admin-config-button');
    $response->assertDontSee('header-manage-accounts-button');
    $response->assertDontSee('dropdown-admin-config-link');
    $response->assertDontSee('dropdown-manage-accounts-link');
    $response->assertDontSee('sidebar-admin-config-link');
    $response->assertDontSee('sidebar-manage-accounts-link');
});
