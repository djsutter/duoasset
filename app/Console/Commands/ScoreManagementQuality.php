<?php

namespace App\Console\Commands;

use App\Models\CompanyFinancial;
use App\Models\Stock;
use App\Services\Stocks\ManagementScoreService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class ScoreManagementQuality extends Command
{
    protected $signature = 'stocks:score-management {--symbol= : Limit processing to one stock symbol}';

    protected $description = 'Evaluate due stock-level Management Quality Scores using locally stored financial data.';

    public function handle(ManagementScoreService $scores): int
    {
        $symbol = strtoupper(trim((string) $this->option('symbol')));
        if ($symbol !== '') {
            $symbols = collect([$symbol]);
        } else {
            $symbols = collect();
            if (Schema::hasTable('stocks')) {
                $symbols = $symbols->merge(Stock::query()->pluck('symbol'));
            }
            if (Schema::hasTable('company_financials')) {
                $symbols = $symbols->merge(CompanyFinancial::query()->distinct()->pluck('symbol'));
            }
            $symbols = $symbols->map(fn ($item) => strtoupper(trim((string) $item)))->filter()->unique()->values();
        }

        $processed = 0;
        $refreshed = 0;
        foreach ($symbols as $item) {
            $result = $scores->getOrRefresh($item);
            $processed++;
            $refreshed += $result['refreshed'] ? 1 : 0;
            $displayScore = $result['snapshot']?->display_score;
            $scoreLabel = $displayScore === null ? 'unavailable' : (string) $displayScore;
            if ($displayScore !== null && $result['snapshot']?->score === null) {
                $scoreLabel .= ' (partial)';
            }
            $this->line(sprintf(
                '%s: %s%s',
                $item,
                $scoreLabel,
                $result['refreshed'] ? ' (refreshed)' : ' (reused or not due)',
            ));
        }

        $this->info("Processed {$processed} stock(s); refreshed {$refreshed} due score(s).");

        return self::SUCCESS;
    }
}
