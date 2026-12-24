<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config(['database.connections.management_migration_test' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]]);
    config(['database.default' => 'management_migration_test']);
    DB::purge('management_migration_test');

    Schema::create('users', function ($table) {
        $table->id();
    });
    Schema::create('stock_buy_setup_alerts', function ($table) {
        $table->id();
    });
});

afterEach(function () {
    DB::purge('management_migration_test');
    config(['database.default' => 'sqlite']);
});

function managementRiskEventIndexesAreComplete(): bool
{
    $indexes = Schema::getIndexes('corporate_governance_risk_events');

    foreach ([
        [['symbol'], false],
        [['event_type'], false],
        [['severity'], false],
        [['is_resolved'], false],
        [['symbol', 'is_resolved', 'event_type'], false],
        [['event_key'], true],
    ] as [$columns, $unique]) {
        $found = collect($indexes)->contains(fn (array $index): bool =>
            $index['columns'] === $columns && (! $unique || $index['unique'])
        );

        if (! $found) {
            return false;
        }
    }

    return max(array_map(fn (array $index): int => strlen($index['name']), $indexes)) <= 64;
}

function managementRiskEventRow(string $eventKey): array
{
    return [
        'symbol' => 'TEST',
        'event_type' => 'cash_runway',
        'severity' => 'warning',
        'detected_date' => '2026-11-09',
        'source' => 'migration-test',
        'evidence' => json_encode(['months' => 3]),
        'is_resolved' => false,
        'resolved_at' => null,
        'event_key' => $eventKey,
        'created_at' => now(),
        'updated_at' => now(),
    ];
}

test('management quality migration creates MySQL-safe risk event indexes and alert columns', function () {
    $migration = require database_path('migrations/2026_11_09_000003_create_management_quality_tables.php');

    $migration->up();

    expect(managementRiskEventIndexesAreComplete())->toBeTrue()
        ->and(Schema::hasTable('management_score_snapshots'))->toBeTrue()
        ->and(Schema::hasTable('management_score_states'))->toBeTrue()
        ->and(Schema::hasTable('management_score_reset_audits'))->toBeTrue()
        ->and(Schema::hasColumn('stock_buy_setup_alerts', 'management_quality_score'))->toBeTrue()
        ->and(Schema::hasColumn('stock_buy_setup_alerts', 'management_quality_coverage_pct'))->toBeTrue();

    DB::table('corporate_governance_risk_events')->insert(managementRiskEventRow('unique-event'));

    try {
        DB::table('corporate_governance_risk_events')->insert(managementRiskEventRow('unique-event'));
        $this->fail('The event_key index must enforce uniqueness.');
    } catch (QueryException) {
        $this->assertSame(1, DB::table('corporate_governance_risk_events')->count());
    }
});

test('management quality migration resumes when tables exist but risk event indexes are missing', function () {
    $migration = require database_path('migrations/2026_11_09_000003_create_management_quality_tables.php');
    $migration->up();

    DB::table('corporate_governance_risk_events')->insert(managementRiskEventRow('preserve-event'));
    DB::table('management_score_states')->insert([
        'symbol' => 'PRESERVE',
        'last_completed_at' => null,
        'last_attempted_at' => null,
        'retry_after' => null,
        'consecutive_failures' => 0,
        'acknowledged_reset_generation' => 0,
        'last_error' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    foreach (Schema::getIndexes('corporate_governance_risk_events') as $index) {
        if (! $index['primary']) {
            DB::statement('DROP INDEX "'.$index['name'].'"');
        }
    }

    Schema::table('corporate_governance_risk_events', function ($table) {
        $table->index('symbol', 'corporate_governance_risk_events_symbol_index');
        $table->index('event_type', 'corporate_governance_risk_events_event_type_index');
        $table->index('severity', 'corporate_governance_risk_events_severity_index');
        $table->index('is_resolved', 'corporate_governance_risk_events_is_resolved_index');
        $table->unique('event_key', 'corporate_governance_risk_events_event_key_unique');
    });

    expect(Schema::getIndexes('corporate_governance_risk_events'))->toHaveCount(6);

    $migration->up();

    expect(managementRiskEventIndexesAreComplete())->toBeTrue()
        ->and(Schema::getIndexes('corporate_governance_risk_events'))->toHaveCount(7)
        ->and(DB::table('corporate_governance_risk_events')->where('event_key', 'preserve-event')->count())->toBe(1)
        ->and(DB::table('management_score_states')->where('symbol', 'PRESERVE')->count())->toBe(1)
        ->and(Schema::hasColumn('stock_buy_setup_alerts', 'management_quality_score'))->toBeTrue()
        ->and(Schema::hasColumn('stock_buy_setup_alerts', 'management_quality_coverage_pct'))->toBeTrue();
});