<?php

use App\Models\Platform;
use Illuminate\Support\Facades\DB;

test('currency seeder preserves existing currencies and inserts missing defaults', function () {
    DB::table('currencies')->insert([
        'currency_code' => 'CAD',
        'numeric_code' => '124',
        'name' => 'Customized Canadian Dollar',
        'symbol' => 'CAD$',
        'type' => 'fiat',
        'scale' => 6,
        'display_scale' => 4,
        'is_active' => false,
    ]);

    $this->seed(Database\Seeders\CurrencySeeder::class);
    $this->seed(Database\Seeders\CurrencySeeder::class);

    expect(DB::table('currencies')->count())->toBe(28)
        ->and(DB::table('currencies')->where('currency_code', 'CAD')->value('name'))->toBe('Customized Canadian Dollar')
        ->and(DB::table('currencies')->where('currency_code', 'CAD')->value('display_scale'))->toBe(4)
        ->and(DB::table('currencies')->where('currency_code', 'CAD')->value('is_active'))->toBe(0)
        ->and(DB::table('currencies')->where('currency_code', 'USD')->exists())->toBeTrue();
});

test('database seeder can be rerun with partial existing data in either mode', function (
    bool $demoMode,
    string $missingUploadDirectory,
    string $missingUploadFilename,
) {
    config(['app.demo_mode' => $demoMode]);

    DB::table('currencies')->insert([
        'currency_code' => 'CAD',
        'numeric_code' => '124',
        'name' => 'Customized Canadian Dollar',
        'symbol' => 'CAD$',
        'type' => 'fiat',
        'scale' => 6,
        'display_scale' => 4,
        'is_active' => false,
    ]);

    $platform = Platform::query()->create([
        'name' => 'Shakepay',
        'type' => 'exchange',
        'notes' => 'Keep these existing platform settings.',
    ]);
    DB::table('platforms')->where('id', $platform->id)->update(['can_trade' => false]);
    $platform->wallets()->create([
        'name' => 'CAD',
        'currency' => 'CAD',
        'is_active' => false,
    ]);

    $existingUploadDirectory = $demoMode ? 'demo-exports/monero' : 'exports/monero';
    DB::table('uploaded_files')->insert([
        'filename' => 'monero-txs.csv',
        'directory' => $existingUploadDirectory,
        'mapper' => 'CustomizedMapper',
        'platform' => 'Monero',
        'wallet' => 'XMR',
        'status' => 'imported',
        'imported_at' => now(),
    ]);

    $tableCounts = fn (): array => collect([
        'users',
        'currencies',
        'platforms',
        'wallets',
        'wallet_addresses',
        'uploaded_files',
        'sectors',
        'industries',
        'sub_industries',
    ])->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])->all();

    $this->artisan('db:seed')->assertExitCode(0);
    $countsAfterFirstSeed = $tableCounts();
    $this->artisan('db:seed')->assertExitCode(0);

    expect($tableCounts())->toBe($countsAfterFirstSeed)
        ->and(DB::table('currencies')->where('currency_code', 'CAD')->value('name'))->toBe('Customized Canadian Dollar')
        ->and(DB::table('currencies')->where('currency_code', 'USD')->exists())->toBeTrue()
        ->and(DB::table('platforms')->where('name', 'Shakepay')->where('type', 'exchange')->count())->toBe(1)
        ->and(DB::table('platforms')->where('id', $platform->id)->value('notes'))->toBe('Keep these existing platform settings.')
        ->and(DB::table('platforms')->where('id', $platform->id)->value('can_trade'))->toBe(0)
        ->and(DB::table('wallets')->where('platform_id', $platform->id)->where('name', 'CAD')->where('currency', 'CAD')->count())->toBe(1)
        ->and(DB::table('wallets')->where('platform_id', $platform->id)->where('name', 'CAD')->value('is_active'))->toBe(0)
        ->and(DB::table('uploaded_files')->where('directory', $existingUploadDirectory)->where('filename', 'monero-txs.csv')->count())->toBe(1)
        ->and(DB::table('uploaded_files')->where('directory', $existingUploadDirectory)->where('filename', 'monero-txs.csv')->value('mapper'))->toBe('CustomizedMapper')
        ->and(DB::table('uploaded_files')->where('directory', $existingUploadDirectory)->where('filename', 'monero-txs.csv')->value('status'))->toBe('imported')
        ->and(DB::table('uploaded_files')->where('directory', $missingUploadDirectory)->where('filename', $missingUploadFilename)->exists())->toBeTrue();
})->with([
    'standard mode' => [false, 'exports/bitcoin', 'BitcoinCore TradeOgre.csv'],
    'demo mode' => [true, 'demo-exports/tradeogre', 'export_trades.csv'],
]);

test('normal and demo uploads with the same filename remain scoped by directory', function () {
    config(['app.demo_mode' => true]);
    $this->artisan('db:seed')->assertExitCode(0);

    DB::table('uploaded_files')
        ->where('directory', 'demo-exports/monero')
        ->where('filename', 'monero-txs.csv')
        ->update(['status' => 'imported']);

    config(['app.demo_mode' => false]);
    $this->artisan('db:seed')->assertExitCode(0);
    $this->artisan('db:seed')->assertExitCode(0);

    expect(DB::table('uploaded_files')->where('filename', 'monero-txs.csv')->count())->toBe(2)
        ->and(DB::table('uploaded_files')->where('directory', 'demo-exports/monero')->where('filename', 'monero-txs.csv')->value('status'))->toBe('imported')
        ->and(DB::table('uploaded_files')->where('directory', 'exports/monero')->where('filename', 'monero-txs.csv')->count())->toBe(1);
});
