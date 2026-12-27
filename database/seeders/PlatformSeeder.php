<?php

namespace Database\Seeders;

use App\Models\Platform;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

class PlatformSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $path = config('app.demo_mode')
            ? database_path('seeders/demo-seed-data.json')
            : database_path('seeders/private/seed-data.json');

        if (file_exists($path)) {
            $json = json_decode(file_get_contents($path), true);

            foreach ($json['exchanges'] as $appData) {
                $this->seedPlatform($appData, 'exchange', true);
            }
            foreach ($json['softwareWallets'] as $appData) {
                $this->seedPlatform(
                    $appData,
                    'software',
                    in_array($appData['name'], ['Atomic Wallet', 'Exodus']),
                );
            }
        } else {
            $platform = Platform::query()->firstOrCreate([
                'name' => 'Shakepay',
                'type' => 'exchange',
            ]);
            foreach (['CAD', 'BTC', 'ETH'] as $currency) {
                $platform->wallets()->firstOrCreate([
                    'name' => $currency,
                    'currency' => $currency,
                ]);
            }
        }
    }

    private function seedPlatform(array $appData, string $type, bool $canTrade): void
    {
        $platform = Platform::query()->firstOrCreate(
            [
                'name' => $appData['name'],
                'type' => $type,
            ],
            [
                'can_trade' => $canTrade,
            ],
        );

        foreach ($appData['wallets'] ?? [] as $walletData) {
            $wallet = $platform->wallets()->firstOrCreate([
                'name' => $walletData['name'],
                'currency' => $walletData['currency'],
            ]);

            foreach ($walletData['addresses'] ?? [] as $address) {
                $wallet->addresses()->firstOrCreate(
                    ['address' => $address['address']],
                    Arr::except($address, ['address', 'wallet_id']),
                );
            }
        }
    }
}
