<?php

namespace App\Livewire\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class ManageAccounts extends Component
{
    use WithPagination;

    public string $search = '';

    public string $filterRole = '';

    public bool $showDeletedAccounts = false;

    /** @var list<int|string> */
    public array $selectedAccountIds = [];

    // Create Account Modal state
    public bool $showCreateModal = false;

    public string $new_name = '';

    public string $new_email = '';

    public string $new_password = '';

    public string $new_role = 'guest';

    public string $new_initial_credit = '';

    // Role Edit Modal state
    public bool $showRoleModal = false;

    public ?int $selectedUserId = null;

    public string $selectedRole = 'guest';

    /** @var list<string> */
    public array $selectedRoles = [];

    // Credit Modal state
    public bool $showCreditModal = false;

    public ?int $creditUserId = null;

    public string $creditAmount = '';

    public string $creditAction = 'add'; // 'add' or 'deduct'

    public string $creditDescription = '';

    // Credit History Modal state
    public bool $showHistoryModal = false;

    public ?int $historyUserId = null;

    protected $queryString = [
        'search' => ['except' => ''],
        'filterRole' => ['except' => ''],
    ];

    public function boot(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! $user->isAdmin()) {
            abort(403, 'Unauthorized. Administrator access required.');
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
        $this->selectedAccountIds = [];
    }

    public function updatingFilterRole(): void
    {
        $this->resetPage();
        $this->selectedAccountIds = [];
    }

    public function updatingShowDeletedAccounts(): void
    {
        $this->resetPage();
        $this->selectedAccountIds = [];
    }

    public function openCreateModal(): void
    {
        $this->resetErrorBag();
        $this->new_name = '';
        $this->new_email = '';
        $this->new_password = '';
        $this->new_role = 'guest';
        $this->new_initial_credit = '';
        $this->showCreateModal = true;
    }

    public function closeCreateModal(): void
    {
        $this->showCreateModal = false;
    }

    public function createAccount(): void
    {
        $this->validate([
            'new_name' => ['required', 'string', 'max:255'],
            'new_email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'new_password' => ['required', 'string', 'min:8'],
            'new_role' => ['required', Rule::enum(UserRole::class)],
            'new_initial_credit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $roleEnum = UserRole::from($this->new_role);
        $viewMode = match ($roleEnum) {
            UserRole::CRYPTO => 'crypto',
            default => 'stocks',
        };

        $user = User::create([
            'name' => $this->new_name,
            'email' => $this->new_email,
            'password' => Hash::make($this->new_password),
            'role' => $roleEnum,
            'view_mode' => $viewMode,
            'credit_balance' => 0.00,
        ]);

        $initialCredit = (float) $this->new_initial_credit;
        if ($initialCredit > 0) {
            $user->applyCredit($initialCredit, 'Initial account credit', Auth::user(), 'initial');
        }

        session()->flash('message', "Account for '{$user->name}' was successfully created with role {$roleEnum->label()}.");
        $this->closeCreateModal();
    }

    public function openRoleModal(int $userId): void
    {
        $this->resetErrorBag();
        $user = User::findOrFail($userId);
        $this->selectedUserId = $user->id;
        $this->selectedRole = $user->role->value;
        $this->selectedRoles = array_map(fn (UserRole $r) => $r->value, $user->assignedRoles());
        $this->showRoleModal = true;
    }

    public function closeRoleModal(): void
    {
        $this->showRoleModal = false;
        $this->selectedUserId = null;
        $this->selectedRole = 'guest';
        $this->selectedRoles = [];
    }

    public function updatedSelectedRole($value): void
    {
        if ($value !== '' && $value !== null) {
            $this->selectedRoles = [$value];
        }
    }

    public function updatedSelectedRoles($value): void
    {
        if (! is_array($value)) {
            return;
        }

        $hasGuest = in_array(UserRole::GUEST->value, $this->selectedRoles, true);
        $nonGuestRoles = array_values(array_filter($this->selectedRoles, fn ($r) => $r !== UserRole::GUEST->value));

        if ($hasGuest && ! empty($nonGuestRoles)) {
            if (end($this->selectedRoles) === UserRole::GUEST->value) {
                $this->selectedRoles = [UserRole::GUEST->value];
            } else {
                $this->selectedRoles = $nonGuestRoles;
            }
        }

        $this->selectedRole = ! empty($this->selectedRoles) ? end($this->selectedRoles) : 'guest';
    }

    public function toggleAssignedRole(string $roleValue): void
    {
        if (in_array($roleValue, $this->selectedRoles, true)) {
            $this->selectedRoles = array_values(array_filter(
                $this->selectedRoles,
                fn (string $v) => $v !== $roleValue
            ));
        } else {
            if ($roleValue === UserRole::GUEST->value) {
                $this->selectedRoles = [UserRole::GUEST->value];
            } else {
                $this->selectedRoles = array_values(array_filter(
                    $this->selectedRoles,
                    fn (string $v) => $v !== UserRole::GUEST->value
                ));
                $this->selectedRoles[] = $roleValue;
            }
        }

        $this->selectedRole = ! empty($this->selectedRoles) ? end($this->selectedRoles) : 'guest';
    }

    public function updateRole(): void
    {
        if (empty($this->selectedRoles) && ! empty($this->selectedRole)) {
            $this->selectedRoles = [$this->selectedRole];
        }

        $this->validate([
            'selectedRoles' => ['nullable', 'array'],
            'selectedRoles.*' => ['string', Rule::enum(UserRole::class)],
            'selectedRole' => ['nullable', 'string'],
        ]);

        $user = User::findOrFail($this->selectedUserId);

        if ($user->id === Auth::id()) {
            $hasAdmin = in_array(UserRole::ADMINISTRATOR->value, $this->selectedRoles, true);

            if (! $hasAdmin) {
                $this->addError('selectedRole', 'You cannot remove administrator privileges from your own active account.');
                $this->addError('selectedRoles', 'You cannot remove administrator privileges from your own active account.');

                return;
            }
        }

        $user->syncRoles($this->selectedRoles);

        $assigned = $user->assignedRoles();
        $roleLabels = empty($assigned) ? 'Guest' : implode(', ', array_map(fn (UserRole $r) => $r->label(), $assigned));
        session()->flash('message', "Role for '{$user->name}' was updated to {$roleLabels}.");
        $this->closeRoleModal();
    }

    public function assignAdditionalRole(int $userId, string $role): void
    {
        $user = User::findOrFail($userId);
        $resolved = UserRole::resolve($role);
        $user->addRole($resolved);

        session()->flash('message', "Added role {$resolved->label()} to '{$user->name}'.");
    }

    public function removeRole(int $userId, ?string $role = null): void
    {
        $user = User::findOrFail($userId);

        if ($user->id === Auth::id()) {
            session()->flash('error', 'You cannot remove administrator privileges from your own active account.');

            return;
        }

        if ($role !== null && trim($role) !== '') {
            $user->removeRole($role);
            session()->flash('message', "Role removed for '{$user->name}'.");

            return;
        }

        $user->removeRole();
        session()->flash('message', "Role removed for '{$user->name}' (reset to Guest).");
    }

    public function activateAccount(int $userId): void
    {
        $this->resetErrorBag('account');
        $user = User::query()->find($userId);

        if (! $user) {
            $message = 'This account is no longer available for activation.';
            $this->addError('account', $message);
            session()->flash('error', $message);

            return;
        }

        if ($user->isAnonymousUser()) {
            $message = 'The system Anonymous User account cannot be activated.';
            $this->addError('account', $message);
            session()->flash('error', $message);

            return;
        }

        if ($user->hasVerifiedEmail()) {
            session()->flash('message', "Account '{$user->name}' is already active and verified.");

            return;
        }

        if (! $user->activateAccount()) {
            $message = "Account '{$user->name}' could not be activated.";
            $this->addError('account', $message);
            session()->flash('error', $message);

            return;
        }

        event(new Verified($user));

        Log::info('auth.account_activated_admin', [
            'admin_id' => Auth::id(),
            'user_id' => $user->id,
            'email' => $user->email,
        ]);

        session()->flash('message', "Account '{$user->name}' was activated and its email verified.");
    }

    public function deleteAccount(int $userId): void
    {
        $this->resetErrorBag('account');
        $user = User::findOrFail($userId);

        if ($user->isAnonymousUser() || ! $user->canBeDeleted()) {
            $this->addError('account', 'The system Anonymous User account cannot be deleted.');
            session()->flash('error', 'The system Anonymous User account cannot be deleted.');

            return;
        }

        if ($user->id === Auth::id()) {
            $this->addError('account', 'You cannot delete your own active administrator account.');
            session()->flash('error', 'You cannot delete your own active administrator account.');

            return;
        }

        $name = $user->name;
        $user->syncRoles([UserRole::GUEST]);
        $user->delete();
        $this->selectedAccountIds = array_values(array_filter(
            $this->selectedAccountIds,
            fn ($selectedId) => (int) $selectedId !== $userId,
        ));
        session()->flash('message', "Account '{$name}' has been soft deleted and reset to Guest.");
    }

    public function deleteSelectedAccounts(): void
    {
        $this->resetErrorBag('account');
        $this->validate([
            'selectedAccountIds' => ['required', 'array', 'min:1'],
            'selectedAccountIds.*' => ['required', 'integer', 'min:1'],
        ]);

        $accountIds = array_values(array_unique(array_map('intval', $this->selectedAccountIds)));
        $users = User::query()->whereIn('id', $accountIds)->get();
        if ($users->count() !== count($accountIds)) {
            $this->addError('account', 'One or more selected accounts are no longer available.');

            return;
        }

        foreach ($users as $user) {
            if ($user->isAnonymousUser() || ! $user->canBeDeleted()) {
                $this->addError('account', 'The system Anonymous User account cannot be deleted.');

                return;
            }
            if ($user->id === Auth::id()) {
                $this->addError('account', 'You cannot delete your own active administrator account.');

                return;
            }
        }

        DB::transaction(function () use ($users): void {
            foreach ($users as $user) {
                $user->syncRoles([UserRole::GUEST]);
                $user->delete();
            }
        });

        $count = $users->count();
        $this->selectedAccountIds = [];
        session()->flash('message', "{$count} selected account(s) have been soft deleted and reset to Guest.");
    }

    public function permanentlyDeleteAccount(int $userId): void
    {
        $this->resetErrorBag('account');
        $user = User::withTrashed()->findOrFail($userId);

        if (! $user->trashed()) {
            $this->addError('account', 'Only soft-deleted accounts can be permanently deleted.');

            return;
        }

        if ($user->isAnonymousUser() || ! $user->canBeDeleted()) {
            $this->addError('account', 'The system Anonymous User account cannot be deleted.');

            return;
        }

        if ($user->id === Auth::id()) {
            $this->addError('account', 'You cannot permanently delete your own active administrator account.');

            return;
        }

        $name = $user->name;
        $user->forceDelete();
        session()->flash('message', "Account '{$name}' has been permanently deleted.");
    }

    public function impersonate(int $userId): void
    {
        $user = User::findOrFail($userId);

        if ($user->isAnonymousUser() || ! $user->canBeImpersonated()) {
            $this->addError('account', 'The system Anonymous User account cannot be impersonated.');
            session()->flash('error', 'The system Anonymous User account cannot be impersonated.');

            return;
        }
    }

    public function openCreditModal(int $userId): void
    {
        $this->resetErrorBag();
        $this->creditUserId = $userId;
        $this->creditAmount = '';
        $this->creditAction = 'add';
        $this->creditDescription = '';
        $this->showCreditModal = true;
    }

    public function closeCreditModal(): void
    {
        $this->showCreditModal = false;
        $this->creditUserId = null;
    }

    public function applyCredit(): void
    {
        $this->validate([
            'creditAmount' => ['required', 'numeric', 'gt:0'],
            'creditAction' => ['required', 'in:add,deduct'],
            'creditDescription' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::findOrFail($this->creditUserId);
        $amount = (float) $this->creditAmount;
        $signedAmount = $this->creditAction === 'deduct' ? -1 * $amount : $amount;
        $type = $this->creditAction === 'deduct' ? 'debit' : 'credit';

        $description = $this->creditDescription ?: ($this->creditAction === 'deduct' ? 'Manual credit deduction' : 'Manual credit grant');

        $credit = $user->applyCredit($signedAmount, $description, Auth::user(), $type);

        session()->flash('message', "Applied {$credit->formattedAmount()} credit to {$user->name}. New balance: {$user->formattedCreditBalance()}.");
        $this->closeCreditModal();
    }

    public function openHistoryModal(int $userId): void
    {
        $this->historyUserId = $userId;
        $this->showHistoryModal = true;
    }

    public function closeHistoryModal(): void
    {
        $this->showHistoryModal = false;
        $this->historyUserId = null;
    }

    public function render()
    {
        User::ensureAnonymousUser();

        $query = User::query();
        if ($this->showDeletedAccounts) {
            $query->withTrashed();
        }

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        if ($this->filterRole !== '') {
            $roleFilter = $this->filterRole;
            $query->where(function ($q) use ($roleFilter) {
                $q->where('role', $roleFilter);
                if (User::hasSchemaColumn('assigned_roles')) {
                    $q->orWhereJsonContains('assigned_roles', $roleFilter);
                }
            });
        }

        $users = $query->orderBy('id', 'asc')->paginate(15);

        $selectedUserForRole = $this->selectedUserId ? User::find($this->selectedUserId) : null;
        $selectedUserForCredit = $this->creditUserId ? User::find($this->creditUserId) : null;
        $selectedUserForHistory = $this->historyUserId ? User::with('credits.admin')->find($this->historyUserId) : null;

        return view('livewire.admin.manage-accounts', [
            'users' => $users,
            'roles' => UserRole::cases(),
            'selectedUserForRole' => $selectedUserForRole,
            'selectedUserForCredit' => $selectedUserForCredit,
            'selectedUserForHistory' => $selectedUserForHistory,
        ])->layout('components.layouts.app', ['title' => 'Manage Accounts - Admin']);
    }
}
