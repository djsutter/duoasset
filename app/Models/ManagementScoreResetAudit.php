<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ManagementScoreResetAudit extends Model
{
    protected $fillable = [
        'generation', 'administrator_id', 'administrator_name', 'administrator_email', 'reset_at',
    ];

    protected $casts = [
        'generation' => 'integer',
        'reset_at' => 'datetime',
    ];
}
