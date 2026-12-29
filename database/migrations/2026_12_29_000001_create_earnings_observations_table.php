<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('earnings_observations', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 32);
            $table->date('report_date');
            $table->string('fiscal_period', 32)->nullable();
            $table->decimal('eps_estimated', 14, 4)->nullable();
            $table->decimal('eps_actual', 14, 4)->nullable();
            $table->bigInteger('revenue_estimated')->nullable();
            $table->bigInteger('revenue_actual')->nullable();
            $table->string('source', 32)->default('fmp');
            $table->json('raw')->nullable();
            $table->timestamp('retrieved_at')->nullable();
            $table->timestamps();

            $table->unique(['symbol', 'report_date'], 'earnings_observations_symbol_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('earnings_observations');
    }
};