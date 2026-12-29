<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class EarningsObservation extends Model
{
    protected $fillable = [
        'symbol',
        'report_date',
        'fiscal_period',
        'eps_estimated',
        'eps_actual',
        'revenue_estimated',
        'revenue_actual',
        'source',
        'raw',
        'retrieved_at',
    ];

    protected $casts = [
        'eps_estimated' => 'decimal:4',
        'eps_actual' => 'decimal:4',
        'revenue_estimated' => 'integer',
        'revenue_actual' => 'integer',
        'raw' => 'array',
        'retrieved_at' => 'datetime',
    ];

    /** @return Attribute<Carbon|null, string|null> */
    protected function reportDate(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value !== null ? Carbon::parse($value) : null,
            set: fn ($value) => $value !== null ? Carbon::parse($value)->toDateString() : null,
        );
    }
}