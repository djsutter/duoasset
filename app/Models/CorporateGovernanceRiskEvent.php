<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CorporateGovernanceRiskEvent extends Model
{
    protected $fillable = [
        'symbol', 'event_type', 'severity', 'detected_date', 'source', 'evidence',
        'is_resolved', 'resolved_at', 'event_key',
    ];

    protected $casts = [
        'detected_date' => 'date',
        'evidence' => 'array',
        'is_resolved' => 'boolean',
        'resolved_at' => 'datetime',
    ];
}
