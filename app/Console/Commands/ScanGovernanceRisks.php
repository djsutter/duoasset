<?php

namespace App\Console\Commands;

use App\Models\CompanyFinancial;
use App\Models\Stock;
use App\Services\Stocks\CorporateGovernanceRiskDetector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class ScanGovernanceRisks extends Command
{
    protected $signature = 'stocks:scan-governance-risks {--symbol= : Limit processing to one stock symbol}';

    protected $description = 'Scan locally persisted financial and earnings data for structured governance risks.';

    public function handle(CorporateGovernanceRiskDetector $detector): int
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

        $count = 0;
        foreach ($symbols as $item) {
            $count += count($detector->scanSymbol($item));
        }

        $this->info('Scanned '.count($symbols).' stock(s); '. $count.' active risk condition(s) detected.');

        return self::SUCCESS;
    }
}