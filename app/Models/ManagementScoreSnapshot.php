<?php

namespace App\Models;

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
}
