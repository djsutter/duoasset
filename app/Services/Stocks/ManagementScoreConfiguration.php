<?php

namespace App\Services\Stocks;

use App\Models\ManagementScoreResetAudit;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManagementScoreConfiguration
{
    public const SETTING_KEY = 'management_quality_scoring_config';

    public const RESET_GENERATION_KEY = 'management_score_reset_generation';

    public const DEFAULTS = [
        'enabled' => true,
        'refresh_interval_days' => 30,
        'minimum_coverage_pct' => 70,
        'component_weights' => ManagementQualityScorer::DEFAULT_COMPONENT_WEIGHTS,
    ];

    public function get(): array
    {
        $stored = json_decode((string) Setting::getValue(self::SETTING_KEY, ''), true);
        $stored = is_array($stored) ? $stored : [];
        $weights = (array) ($stored['component_weights'] ?? []);
        $componentWeights = [];
        foreach (self::DEFAULTS['component_weights'] as $key => $default) {
            $componentWeights[$key] = max(0, (int) ($weights[$key] ?? $default));
        }

        return [
            'enabled' => (bool) ($stored['enabled'] ?? self::DEFAULTS['enabled']),
            'refresh_interval_days' => max(1, (int) ($stored['refresh_interval_days'] ?? self::DEFAULTS['refresh_interval_days'])),
            'minimum_coverage_pct' => max(0, min(100, (float) ($stored['minimum_coverage_pct'] ?? self::DEFAULTS['minimum_coverage_pct']))),
            'component_weights' => $componentWeights,
        ];
    }

    public function save(array $input): array
    {
        $errors = [];
        $interval = $input['refresh_interval_days'] ?? null;
        $coverage = $input['minimum_coverage_pct'] ?? null;
        if (filter_var($interval, FILTER_VALIDATE_INT) === false || (int) $interval < 1 || (int) $interval > 365) {
            $errors['managementConfig.refresh_interval_days'] = 'Refresh interval must be between 1 and 365 days.';
        }
        if (! is_numeric($coverage) || (float) $coverage < 0 || (float) $coverage > 100) {
            $errors['managementConfig.minimum_coverage_pct'] = 'Minimum coverage must be between 0 and 100 percent.';
        }

        $weights = (array) ($input['component_weights'] ?? []);
        $sum = 0;
        foreach (ManagementQualityScorer::DEFAULT_COMPONENT_WEIGHTS as $key => $_default) {
            $weight = $weights[$key] ?? null;
            if (filter_var($weight, FILTER_VALIDATE_INT) === false || (int) $weight < 0 || (int) $weight > 100) {
                $errors['managementConfig.component_weights.'.$key] = 'Each component weight must be between 0 and 100.';

                continue;
            }
            $sum += (int) $weight;
        }
        if ($sum <= 0) {
            $errors['managementConfig.component_weights'] = 'At least one component weight must be greater than zero.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $config = [
            'enabled' => (bool) ($input['enabled'] ?? false),
            'refresh_interval_days' => (int) $interval,
            'minimum_coverage_pct' => (float) $coverage,
            'component_weights' => array_map(fn ($value) => (int) $value, $weights),
        ];

        Setting::setValue(self::SETTING_KEY, json_encode($config, JSON_THROW_ON_ERROR));

        return $config;
    }

    public function resetThrottling(User $administrator): int
    {
        return DB::transaction(function () use ($administrator): int {
            Setting::query()->firstOrCreate(['key' => self::RESET_GENERATION_KEY], ['value' => '0']);
            $row = Setting::query()->where('key', self::RESET_GENERATION_KEY)->lockForUpdate()->firstOrFail();
            $generation = ((int) $row->value) + 1;
            $row->value = (string) $generation;
            $row->save();
            Setting::setValue('management_score_last_reset_at', now()->toIso8601String());
            Setting::setValue('management_score_last_reset_by', (string) $administrator->getKey());
            ManagementScoreResetAudit::query()->create([
                'generation' => $generation,
                'administrator_id' => $administrator->getKey(),
                'administrator_name' => $administrator->name,
                'administrator_email' => $administrator->email,
                'reset_at' => now(),
            ]);

            return $generation;
        });
    }

    public function resetGeneration(): int
    {
        return max(0, (int) Setting::getValue(self::RESET_GENERATION_KEY, 0));
    }
}
