<?php

namespace App\Services\Events;

use App\Models\Admin\Archive\ArchivedPlayerProgression;
use Illuminate\Support\Facades\Cache;

/**
 * What players earn in real matches, to judge how long an event pass takes.
 */
class MatchExperienceEstimate
{
    const DAYS = 30;

    /**
     * @return array{matches: int, average: int, perPlayerDay: float}
     *     matches: finished matches of single players in the period, average: XP per match,
     *     perPlayerDay: matches of a player on a day they play
     */
    public static function get(): array
    {
        return Cache::remember('matchExperienceEstimate', 3600, function () {
            $base = ArchivedPlayerProgression::query()
                ->where('created_at', '>=', now()->subDays(static::DAYS))
                ->where('has_quit', false)
                ->where('gained_experience', '>', 0);

            $matches = (clone $base)->count();
            $playerDays = $matches === 0 ? 0 : (clone $base)
                ->selectRaw('count(distinct user_id) as players')
                ->groupByRaw('date(created_at)')
                ->pluck('players')
                ->sum();

            return [
                'matches' => $matches,
                'average' => $matches === 0 ? 0 : (int) round((clone $base)->avg('gained_experience')),
                'perPlayerDay' => $playerDays === 0 ? 0.0 : round($matches / $playerDays, 1),
            ];
        });
    }
}
