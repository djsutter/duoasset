<?php

namespace App\Services\Earnings;

use App\Models\EarningsObservation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

class EarningsObservationWriter
{
    private const VALUE_FIELDS = [
        'fiscal_period',
        'eps_estimated',
        'eps_actual',
        'revenue_estimated',
        'revenue_actual',
        'source',
        'raw',
        'retrieved_at',
    ];

    /**
     * @param  iterable<array<string, mixed>>  $rows
     */
    public function upsertRows(iterable $rows, bool $preserveExisting = false): int
    {
        $normalized = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $observation = $this->normalizeRow($row);
            if ($observation === null) {
                continue;
            }

            $key = $observation['symbol'].'|'.$observation['report_date'];
            if (! isset($normalized[$key])) {
                $normalized[$key] = $observation;

                continue;
            }

            foreach (self::VALUE_FIELDS as $field) {
                if ($observation[$field] !== null) {
                    $normalized[$key][$field] = $observation[$field];
                }
            }
        }

        if ($normalized === []) {
            return 0;
        }

        $written = 0;
        foreach (array_chunk(array_values($normalized), 150) as $batch) {
            $existing = EarningsObservation::query()
                ->where(function ($query) use ($batch) {
                    foreach ($batch as $row) {
                        $query->orWhere(fn ($pair) => $pair
                            ->where('symbol', $row['symbol'])
                            ->where('report_date', $row['report_date']));
                    }
                })
                ->get()
                ->keyBy(fn (EarningsObservation $row) => $row->symbol.'|'.$row->report_date?->toDateString());

            $now = now();
            $values = [];
            foreach ($batch as $row) {
                $key = $row['symbol'].'|'.$row['report_date'];
                $stored = $existing->get($key);
                $attributes = $row;

                foreach (self::VALUE_FIELDS as $field) {
                    $newValue = $attributes[$field];
                    $oldValue = $stored?->{$field};
                    if ($newValue === null || ($preserveExisting && $oldValue !== null)) {
                        $attributes[$field] = $oldValue;
                    }
                }

                if (is_array($attributes['raw'])) {
                    $attributes['raw'] = json_encode($attributes['raw'], JSON_THROW_ON_ERROR);
                }

                $attributes['created_at'] = $stored?->created_at ?? $now;
                $attributes['updated_at'] = $now;
                $values[] = $attributes;
            }

            DB::table('earnings_observations')->upsert(
                $values,
                ['symbol', 'report_date'],
                [...self::VALUE_FIELDS, 'updated_at'],
            );
            $written += count($values);
        }

        return $written;
    }

    /** @return array<string, mixed>|null */
    public function normalizeRow(array $row): ?array
    {
        $symbol = strtoupper(trim((string) ($row['symbol'] ?? '')));
        $date = $row['report_date'] ?? $row['date'] ?? $row['reportDate'] ?? null;
        if ($symbol === '' || ! is_string($date) || trim($date) === '') {
            return null;
        }

        try {
            $reportDate = CarbonImmutable::parse($date)->toDateString();
        } catch (Throwable) {
            return null;
        }

        $epsEstimated = $this->number($row['eps_estimated'] ?? $row['epsEstimated'] ?? $row['estimatedEarning'] ?? null);
        $epsActual = $this->number($row['eps_actual'] ?? $row['epsActual'] ?? $row['actualEarningResult'] ?? $row['eps'] ?? null);
        $revenueEstimated = $this->number($row['revenue_estimated'] ?? $row['revenueEstimated'] ?? null, true);
        $revenueActual = $this->number($row['revenue_actual'] ?? $row['revenueActual'] ?? $row['revenue'] ?? null, true);

        if ($epsEstimated === null && $epsActual === null && $revenueEstimated === null && $revenueActual === null) {
            return null;
        }

        return [
            'symbol' => $symbol,
            'report_date' => $reportDate,
            'fiscal_period' => $row['fiscal_period'] ?? $row['fiscalDateEnding'] ?? null,
            'eps_estimated' => $epsEstimated,
            'eps_actual' => $epsActual,
            'revenue_estimated' => $revenueEstimated,
            'revenue_actual' => $revenueActual,
            'source' => $row['source'] ?? 'fmp',
            'raw' => is_array($row['raw'] ?? null) ? $row['raw'] : $row,
            'retrieved_at' => $row['retrieved_at'] ?? now(),
        ];
    }

    private function number(mixed $value, bool $integer = false): int|float|null
    {
        if (! is_numeric($value) || ! is_finite((float) $value)) {
            return null;
        }

        return $integer ? (int) round((float) $value) : round((float) $value, 4);
    }
}