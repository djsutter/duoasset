<?php

namespace App\Models;

use App\Services\Stocks\ManagementQualityScorer;
use Illuminate\Database\Eloquent\Model;

class ManagementScoreSnapshot extends Model
{
    protected $fillable = [
        'symbol', 'calculated_at', 'financial_as_of', 'score', 'coverage_pct', 'status',
        'components', 'metrics', 'excluded_metrics', 'observations', 'algorithm_version',
        'configuration_fingerprint',
    ];

    protected $casts = [
        'calculated_at' => 'datetime',
        'financial_as_of' => 'date',
        'score' => 'integer',
        'coverage_pct' => 'decimal:2',
        'components' => 'array',
        'metrics' => 'array',
        'excluded_metrics' => 'array',
        'observations' => 'array',
    ];

    public function getDisplayScoreAttribute(): ?int
    {
        $observations = $this->observations ?? [];
        $earnedPoints = $observations['earned_points'] ?? null;
        $availablePoints = $observations['available_points'] ?? null;

        if (! array_key_exists('earned_points', $observations) || ! array_key_exists('available_points', $observations)) {
            $components = $this->components ?? [];
            $earnedPoints = array_sum(array_map(fn (array $component) => (float) ($component['earned_points'] ?? 0), $components));
            $availablePoints = array_sum(array_map(fn (array $component) => (float) ($component['available_points'] ?? 0), $components));
        }

        if (is_numeric($earnedPoints) && is_numeric($availablePoints) && (float) $availablePoints > 0) {
            return (int) max(0, min(100, round(((float) $earnedPoints / (float) $availablePoints) * 100)));
        }

        return $this->score === null ? null : (int) $this->score;
    }

    public function getAvailableComponentCountAttribute(): int
    {
        return collect($this->components ?? [])
            ->filter(fn (array $component) => isset($component['available_points'])
                ? (float) $component['available_points'] > 0
                : ($component['score'] ?? null) !== null)
            ->count();
    }

    public function getComponentUnavailableReason(string $componentKey): ?string
    {
        $metricKeys = ManagementQualityScorer::metricKeysForComponent($componentKey);
        $reasons = [];

        foreach ($metricKeys as $metricKey) {
            $metric = ($this->metrics ?? [])[$metricKey] ?? null;
            if (($metric['status'] ?? null) !== 'available' && is_string($metric['reason'] ?? null) && $metric['reason'] !== '') {
                $reasons[] = $metric['reason'];
            }
        }

        foreach ($this->excluded_metrics ?? [] as $excludedMetric) {
            if (in_array($excludedMetric['metric'] ?? null, $metricKeys, true) && is_string($excludedMetric['reason'] ?? null)) {
                $reasons[] = $excludedMetric['reason'];
            }
        }

        $reasons = array_values(array_unique($reasons));
        if ($reasons !== []) {
            return implode(' ', $reasons);
        }

        return match ($componentKey) {
            'earnings_reliability' => 'Historical earnings estimates and actual results are not sufficiently available.',
            'insider_alignment' => 'Insider ownership and transaction history have not been collected.',
            'executive_compensation' => 'Executive compensation and peer benchmarks are not available.',
            'leadership_stability' => 'Historical executive roster information is not available.',
            default => 'Required local data for this component is not available.',
        };
    }
}
