<?php

namespace App\Services\Notifications;

class GuestEpsDigestPreview
{
    public const RESULTS_LIMIT = 3;

    /**
     * @param  array<string, mixed>  $digest
     * @return array<string, mixed>
     */
    public function limit(array $digest): array
    {
        $surprises = array_slice((array) ($digest['market_surprises'] ?? []), 0, self::RESULTS_LIMIT);
        $misses = array_slice(
            (array) ($digest['market_misses'] ?? []),
            0,
            max(0, self::RESULTS_LIMIT - count($surprises)),
        );
        $counts = $digest['summary_counts'] ?? [];
        $counts['market_surprises_displayed'] = count($surprises);
        $counts['market_misses_displayed'] = count($misses);
        $counts['top_scores_displayed'] = 0;
        $counts['watchlist_surprises'] = 0;
        $counts['watchlist_misses'] = 0;

        $digest['market_surprises'] = $surprises;
        $digest['market_misses'] = $misses;
        $digest['top_scores'] = [];
        $digest['watchlist_surprises'] = [];
        $digest['watchlist_misses'] = [];
        $digest['has_watchlist'] = false;
        $digest['summary_counts'] = $counts;
        $digest['is_guest_preview'] = true;
        $digest['is_empty'] = $surprises === [] && $misses === [];

        return $digest;
    }
}
