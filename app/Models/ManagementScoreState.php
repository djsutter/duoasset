<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ManagementScoreState extends Model
{
    protected $fillable = [
        'symbol', 'last_completed_at', 'last_attempted_at', 'retry_after',
        'consecutive_failures', 'acknowledged_reset_generation', 'last_error',
    ];

    protected $casts = [
        'last_completed_at' => 'datetime',
        'last_attempted_at' => 'datetime',
        'retry_after' => 'datetime',
        'consecutive_failures' => 'integer',
        'acknowledged_reset_generation' => 'integer',
    ];
}
