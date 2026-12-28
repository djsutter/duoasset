<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Livewire\Admin\Configuration;
use App\Models\ManagementScoreResetAudit;
use App\Models\Setting;
use App\Models\User;
use App\Services\Stocks\ManagementScoreConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminManagementQualityConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_management_scoring_settings_with_validated_weights(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);
        $this->actingAs($admin);

        Livewire::test(Configuration::class)
            ->assertSee('Management Quality Scoring')
            ->assertSee('Reset Management Score Throttling')
            ->set('managementConfig.refresh_interval_days', 45)
            ->set('managementConfig.minimum_coverage_pct', 75)
            ->set('managementConfig.component_weights.capital_allocation', 25)
            ->call('saveManagementConfig')
            ->assertSee('Management Quality Scoring settings saved.');

        $config = app(ManagementScoreConfiguration::class)->get();
        $this->assertSame(45, $config['refresh_interval_days']);
        $this->assertSame(75.0, $config['minimum_coverage_pct']);
        $this->assertSame(25, $config['component_weights']['capital_allocation']);
    }

    public function test_management_score_reset_records_generation_time_and_administrator(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);
        $this->actingAs($admin);

        Livewire::test(Configuration::class)
            ->call('resetManagementScoreThrottling')
            ->assertSee('Eligible stocks will be refreshed in the next setup scoring job.');

        $this->assertSame(1, app(ManagementScoreConfiguration::class)->resetGeneration());
        $this->assertSame((string) $admin->id, Setting::getValue('management_score_last_reset_by'));
        $this->assertNotNull(Setting::getValue('management_score_last_reset_at'));
        $this->assertDatabaseHas('management_score_reset_audits', [
            'generation' => 1,
            'administrator_id' => $admin->id,
            'administrator_email' => $admin->email,
        ]);

        app(ManagementScoreConfiguration::class)->resetThrottling($admin);
        $this->assertSame(2, ManagementScoreResetAudit::query()->count());
    }

    public function test_invalid_component_weights_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);
        $this->actingAs($admin);

        Livewire::test(Configuration::class)
            ->set('managementConfig.component_weights.capital_allocation', -1)
            ->call('saveManagementConfig')
            ->assertHasErrors('managementConfig.component_weights.capital_allocation');
    }
}
