<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('management_score_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 32)->index();
            $table->timestamp('calculated_at')->index();
            $table->date('financial_as_of')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->decimal('coverage_pct', 5, 2)->default(0);
            $table->string('status', 24)->index();
            $table->json('components');
            $table->json('metrics');
            $table->json('excluded_metrics');
            $table->json('observations');
            $table->string('algorithm_version', 32);
            $table->string('configuration_fingerprint', 64);
            $table->timestamps();
            $table->index(['symbol', 'calculated_at']);
        });

        Schema::create('management_score_states', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 32)->unique();
            $table->timestamp('last_completed_at')->nullable();
            $table->timestamp('last_attempted_at')->nullable();
            $table->timestamp('retry_after')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->unsignedBigInteger('acknowledged_reset_generation')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('management_score_reset_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('generation')->unique();
            $table->foreignId('administrator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('administrator_name')->nullable();
            $table->string('administrator_email')->nullable();
            $table->timestamp('reset_at');
            $table->timestamps();
        });

        Schema::create('corporate_governance_risk_events', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 32)->index();
            $table->string('event_type', 64)->index();
            $table->string('severity', 32)->index();
            $table->date('detected_date');
            $table->string('source', 100);
            $table->json('evidence');
            $table->boolean('is_resolved')->default(false)->index();
            $table->timestamp('resolved_at')->nullable();
            $table->string('event_key', 120)->unique();
            $table->timestamps();
            $table->index(['symbol', 'is_resolved', 'event_type']);
        });

        if (Schema::hasTable('stock_buy_setup_alerts') && ! Schema::hasColumn('stock_buy_setup_alerts', 'management_quality_score')) {
            Schema::table('stock_buy_setup_alerts', function (Blueprint $table) {
                $table->unsignedTinyInteger('management_quality_score')->nullable();
                $table->decimal('management_quality_coverage_pct', 5, 2)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_buy_setup_alerts') && Schema::hasColumn('stock_buy_setup_alerts', 'management_quality_score')) {
            Schema::table('stock_buy_setup_alerts', function (Blueprint $table) {
                $table->dropColumn(['management_quality_score', 'management_quality_coverage_pct']);
            });
        }

        Schema::dropIfExists('corporate_governance_risk_events');
        Schema::dropIfExists('management_score_reset_audits');
        Schema::dropIfExists('management_score_states');
        Schema::dropIfExists('management_score_snapshots');
    }
};