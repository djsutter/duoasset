<?php

namespace Tests\Feature\Watchlists;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationLifecycleTest extends TestCase
{
    public function test_fresh_database_migrations_and_rollbacks_execute_cleanly(): void
    {
        // 1. Fresh migrations on a fresh schema
        $this->artisan('migrate:fresh')->assertExitCode(0);

        $this->assertTrue(Schema::hasTable('watchlists'));
        $this->assertTrue(Schema::hasColumn('watchlists', 'auto_provisioned_at'));
        $this->assertTrue(Schema::hasTable('earnings_events'));
        $this->assertTrue(Schema::hasColumn('earnings_events', 'report_date'));

        // 2. Rollback through migration 000004 (earnings_events nullable report_date)
        $this->rollbackThrough('2026_11_10_000004_make_report_date_nullable_on_earnings_events_table');
        $reportDateColumn = collect(DB::select("PRAGMA table_info('earnings_events')"))
            ->firstWhere('name', 'report_date');
        $this->assertNotNull($reportDateColumn);
        $this->assertSame(1, (int) $reportDateColumn->notnull, 'Rolling back migration 000004 should restore report_date to non-nullable');

        // 3. Rollback migration 000003 (no-op migration: must NOT drop auto_provisioned_at because 000002 owns it)
        $this->rollbackThrough('2026_11_10_000003_add_auto_provisioned_at_to_watchlists_table');
        $this->assertTrue(
            Schema::hasColumn('watchlists', 'auto_provisioned_at'),
            'Migration 000003 must not drop auto_provisioned_at column owned by migration 000002'
        );

        // 4. Rollback migration 000002 (which owns auto_provisioned_at)
        $this->rollbackThrough('2026_11_10_000002_ensure_default_watchlists_and_recommendations_for_existing_users');
        $this->assertFalse(
            Schema::hasColumn('watchlists', 'auto_provisioned_at'),
            'Migration 000002 rollback should drop auto_provisioned_at column'
        );

        // 5. Re-run migrations to bring database up to date
        $this->artisan('migrate')->assertExitCode(0);
        $this->assertTrue(Schema::hasColumn('watchlists', 'auto_provisioned_at'));
        $this->assertTrue(Schema::hasColumn('earnings_events', 'report_date'));
        $reportDateColumn = collect(DB::select("PRAGMA table_info('earnings_events')"))
            ->firstWhere('name', 'report_date');
        $this->assertNotNull($reportDateColumn);
        $this->assertSame(0, (int) $reportDateColumn->notnull, 'Reapplying migration 000004 should make report_date nullable');
    }

    private function rollbackThrough(string $migration): void
    {
        $applied = DB::table('migrations')
            ->orderByDesc('batch')
            ->orderByDesc('migration')
            ->pluck('migration')
            ->all();
        $targetIndex = array_search($migration, $applied, true);

        $this->assertNotFalse($targetIndex, "Migration {$migration} must be applied before rollback");
        $this->artisan('migrate:rollback', ['--step' => $targetIndex + 1])->assertExitCode(0);
    }
}
