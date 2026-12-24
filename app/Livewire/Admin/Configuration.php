<?php

namespace App\Livewire\Admin;

use App\Enums\UserRole;
use App\Models\CompanyFinancial;
use App\Models\MarketDataPayload;
use App\Models\ManagementScoreSnapshot;
use App\Models\ManagementScoreState;
use App\Models\Stock;
use App\Models\StockBuySetupRun;
use App\Models\User;
use App\Models\UserCredit;
use App\Notifications\AdminTestNotification;
use App\Services\Admin\LogReaderService;
use App\Services\MarketData\FinancialStorageConfigService;
use App\Services\Stocks\ManagementScoreConfiguration;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

class Configuration extends Component
{
    public string $tab = 'overview';

    public ?string $testEmailStatus = null;

    public ?string $testEmailError = null;

    public ?string $financialStorageStatus = null;

    public array $managementConfig = [];

    public ?string $managementConfigStatus = null;

    protected $queryString = [
        'tab' => ['except' => 'overview'],
    ];

    public function mount(): void
    {
        $this->managementConfig = app(ManagementScoreConfiguration::class)->get();
    }

    public function boot(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! $user->isAdmin()) {
            abort(403, 'Unauthorized. Administrator access required.');
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['overview', 'accounts', 'logs', 'setup-run', 'storage'], true)) {
            $this->tab = $tab;
        }
    }

    public function toggleFinancialStorage(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! $user->isAdmin()) {
            abort(403, 'Unauthorized. Administrator access required.');
        }

        $service = app(FinancialStorageConfigService::class);
        $newState = $service->toggle();

        $this->financialStorageStatus = $newState
            ? __('Financial statement storage and caching has been ENABLED application-wide.')
            : __('Financial statement storage and caching has been DISABLED application-wide (bypassing storage non-destructively).');
    }

    public function setFinancialStorage(bool $enabled): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! $user->isAdmin()) {
            abort(403, 'Unauthorized. Administrator access required.');
        }

        $service = app(FinancialStorageConfigService::class);
        $service->setEnabled($enabled);

        $this->financialStorageStatus = $enabled
            ? __('Financial statement storage and caching has been ENABLED application-wide.')
            : __('Financial statement storage and caching has been DISABLED application-wide (bypassing storage non-destructively).');
    }

    public function dismissFinancialStorageStatus(): void
    {
        $this->financialStorageStatus = null;
    }

    public function saveManagementConfig(): void
    {
        $this->authorizeAdministrator();

        $this->managementConfig = app(ManagementScoreConfiguration::class)->save($this->managementConfig);
        $this->managementConfigStatus = __('Management Quality Scoring settings saved.');
    }

    public function resetManagementScoreThrottling(): void
    {
        $administrator = $this->authorizeAdministrator();
        app(ManagementScoreConfiguration::class)->resetThrottling($administrator);
        $this->managementConfigStatus = __('Management score throttling reset. Eligible stocks will be refreshed in the next setup scoring job.');
    }

    private function authorizeAdministrator(): User
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! $user->isAdmin()) {
            abort(403, 'Unauthorized. Administrator access required.');
        }

        return $user;
    }

    public function sendTestEmail(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! $user->isAdmin()) {
            abort(403, 'Unauthorized. Administrator access required.');
        }

        $this->testEmailStatus = null;
        $this->testEmailError = null;

        $sender = config('mail.from.address') ?: 'duoasset@12pro.ca';

        try {
            $user->notify(new AdminTestNotification(now(), $sender));

            Log::info('admin.test_email_sent', [
                'admin_id' => $user->id,
                'email' => $user->email,
                'sender' => $sender,
                'timestamp' => now()->toIso8601String(),
            ]);

            $this->testEmailStatus = "Test verification email successfully dispatched to {$user->email} from {$sender}.";
        } catch (\Throwable $e) {
            Log::error('admin.test_email_failed', [
                'admin_id' => $user->id,
                'email' => $user->email,
                'sender' => $sender,
                'error' => $e->getMessage(),
                'exception' => get_class($e),
            ]);

            $this->testEmailError = "Failed to dispatch test email to {$user->email}: {$e->getMessage()}";
        }
    }

    public function render()
    {
        $totalUsers = User::count();
        $adminCount = User::where('role', UserRole::ADMINISTRATOR)->count();
        $fullSubCount = User::where('role', UserRole::FULL_SUBSCRIPTION)->count();
        $equitiesCount = User::where('role', UserRole::EQUITIES)->count();
        $cryptoCount = User::where('role', UserRole::CRYPTO)->count();
        $guestCount = User::where('role', UserRole::GUEST)->count();

        $totalSubscribers = $fullSubCount + $equitiesCount + $cryptoCount;
        $totalCreditsAllocated = UserCredit::where('amount', '>', 0)->sum('amount');
        $netOutstandingCredits = User::sum('credit_balance');

        $lastSetupRun = StockBuySetupRun::orderByDesc('id')->first();
        /** @var LogReaderService $logService */
        $logService = app(LogReaderService::class);
        $logSummary = $logService->getLogs(null, LogReaderService::TYPE_ALL, LogReaderService::LEVEL_ALL, '', 1)['summary'];

        $financialStorageService = app(FinancialStorageConfigService::class);
        $financialStorageEnabled = $financialStorageService->isEnabled();
        $storedFinancialCount = CompanyFinancial::count();
        $storedPayloadCount = MarketDataPayload::whereIn('data_type', [
            'income', 'balance_sheet', 'cash_flow',
            'refresh_income', 'refresh_balance_sheet', 'refresh_cash_flow',
        ])->count();
        $storedIncomeCount = CompanyFinancial::where('statement_type', CompanyFinancial::TYPE_INCOME)->count();
        $storedBalanceCount = CompanyFinancial::where('statement_type', CompanyFinancial::TYPE_BALANCE_SHEET)->count();
        $storedCashFlowCount = CompanyFinancial::where('statement_type', CompanyFinancial::TYPE_CASH_FLOW)->count();

        $managementConfig = app(ManagementScoreConfiguration::class)->get();
        $managementLastRun = null;
        $managementScoredStockCount = 0;
        $managementInsufficientCount = 0;
        $managementFailedCount = 0;
        $managementDueCount = 0;
        if (Schema::hasTable('management_score_snapshots')) {
            $latestSnapshotIds = ManagementScoreSnapshot::query()->selectRaw('MAX(id)')->groupBy('symbol');
            $latestSnapshots = ManagementScoreSnapshot::query()->whereIn('id', $latestSnapshotIds);
            $managementLastRun = ManagementScoreSnapshot::query()->orderByDesc('calculated_at')->value('calculated_at');
            $managementScoredStockCount = (clone $latestSnapshots)->whereNotNull('score')->count();
            $managementInsufficientCount = (clone $latestSnapshots)->where('status', 'insufficient_coverage')->count();
        }
        if (Schema::hasTable('management_score_states')) {
            $managementFailedCount = ManagementScoreState::query()->whereNotNull('last_error')->count();
            $generation = app(ManagementScoreConfiguration::class)->resetGeneration();
            $knownSymbols = CompanyFinancial::query()->select('symbol')->distinct();
            if (Schema::hasTable('stocks')) {
                $knownSymbols = $knownSymbols->union(Stock::query()->select('symbol'));
            }
            $managementDueCount = DB::query()
                ->fromSub($knownSymbols, 'known_management_symbols')
                ->leftJoin('management_score_states', 'known_management_symbols.symbol', '=', 'management_score_states.symbol')
                ->where(function ($query) use ($managementConfig, $generation) {
                    $query->whereNull('management_score_states.id')
                        ->orWhere(function ($query) use ($managementConfig, $generation) {
                            $query->where(function ($query) use ($managementConfig, $generation) {
                                $query->whereNull('management_score_states.last_completed_at')
                                    ->orWhere('management_score_states.acknowledged_reset_generation', '<', $generation)
                                    ->orWhere('management_score_states.last_completed_at', '<=', now()->subDays($managementConfig['refresh_interval_days']));
                            })
                                ->where(function ($query) {
                                    $query->whereNull('management_score_states.retry_after')
                                        ->orWhere('management_score_states.retry_after', '<=', now());
                                });
                        });
                })
                ->count();
        }
        $lastManagementReset = \App\Models\Setting::getValue('management_score_last_reset_at');
        $lastManagementResetBy = \App\Models\Setting::getValue('management_score_last_reset_by');

        return view('livewire.admin.configuration', [
            'totalUsers' => $totalUsers,
            'adminCount' => $adminCount,
            'fullSubCount' => $fullSubCount,
            'equitiesCount' => $equitiesCount,
            'cryptoCount' => $cryptoCount,
            'guestCount' => $guestCount,
            'totalSubscribers' => $totalSubscribers,
            'totalCreditsAllocated' => $totalCreditsAllocated,
            'netOutstandingCredits' => $netOutstandingCredits,
            'lastSetupRun' => $lastSetupRun,
            'logSummary' => $logSummary,
            'financialStorageEnabled' => $financialStorageEnabled,
            'storedFinancialCount' => $storedFinancialCount,
            'storedPayloadCount' => $storedPayloadCount,
            'storedIncomeCount' => $storedIncomeCount,
            'storedBalanceCount' => $storedBalanceCount,
            'storedCashFlowCount' => $storedCashFlowCount,
            'managementConfig' => $managementConfig,
            'managementLastRun' => $managementLastRun,
            'managementScoredStockCount' => $managementScoredStockCount,
            'managementDueCount' => $managementDueCount,
            'managementInsufficientCount' => $managementInsufficientCount,
            'managementFailedCount' => $managementFailedCount,
            'lastManagementReset' => $lastManagementReset,
            'lastManagementResetBy' => $lastManagementResetBy ? User::find($lastManagementResetBy) : null,
        ])->layout('components.layouts.app', ['title' => 'Admin Configuration - DuoAsset']);
    }
}
