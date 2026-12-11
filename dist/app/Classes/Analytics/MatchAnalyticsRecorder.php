<?php

namespace App\Classes\Analytics;

use App\Models\Admin\Analytics\AnalyticsEvent;
use App\Models\Admin\Analytics\AnalyticsLoadout;
use App\Models\Admin\Analytics\AnalyticsMatch;
use App\Models\Admin\Analytics\AnalyticsMatchPlayer;
use App\Models\Admin\Archive\ArchivedPlayerProgression;
use App\Models\Game\Matchmaking\Game;
use App\Models\User\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Stores the analytics the game sends. Only the host of a match may report for it, and nothing here
 * may ever fail the request: the game does not need an answer, so errors are logged and swallowed.
 */
class MatchAnalyticsRecorder
{
    private const INSERT_CHUNK = 500;

    /**
     * Events of one gameDataAnalytics/batch request. Only gm_* events are kept, deduplicated by event id.
     */
    public static function recordBatch(User $user, array $events): void
    {
        try {
            $rowsByMatch = [];
            $loadouts = [];
            foreach ($events as $event) {
                $row = MatchAnalyticsParser::parseEvent($event);
                if ($row === null) {
                    continue;
                }
                $rowsByMatch[$row['analytics_match_id']][] = $row;

                if ($row['event_type'] === MatchAnalyticsParser::LOADOUT_EVENT) {
                    $loadout = MatchAnalyticsParser::parseLoadout($event['data']);
                    if ($loadout !== null) {
                        $loadouts[] = $loadout;
                    }
                }
            }

            $now = now();
            foreach ($rowsByMatch as $matchId => $rows) {
                if (! static::canReport($user, $matchId)) {
                    continue;
                }
                $rows = array_map(function (array $row) use ($now) {
                    $row['data'] = json_encode($row['data']);
                    $row['created_at'] = $now;

                    return $row;
                }, $rows);
                foreach (array_chunk($rows, static::INSERT_CHUNK) as $chunk) {
                    AnalyticsEvent::insertOrIgnore($chunk);
                }
            }

            foreach ($loadouts as $loadout) {
                if (! static::canReport($user, $loadout['analytics_match_id'])) {
                    continue;
                }
                foreach (['powers', 'perks', 'cosmetics'] as $key) {
                    $loadout[$key] = json_encode($loadout[$key]);
                }
                $loadout['created_at'] = $now;
                $loadout['updated_at'] = $now;
                AnalyticsLoadout::insertOrIgnore($loadout);
            }
        } catch (\Throwable $e) {
            Log::warning('Could not store analytics events: '.$e->getMessage());
        }
    }

    /**
     * The data object of an EndOfMatchMetric. Stored once per match.
     */
    public static function recordEndOfMatch(User $user, array $data): void
    {
        try {
            $parsed = MatchAnalyticsParser::parseEndOfMatch($data);
            if ($parsed === null) {
                return;
            }
            $matchId = $parsed['match']['id'];
            if (! static::canReport($user, $matchId) || AnalyticsMatch::whereKey($matchId)->exists()) {
                return;
            }

            DB::transaction(function () use ($parsed, $data) {
                $now = now();
                AnalyticsMatch::insertOrIgnore([
                    ...$parsed['match'],
                    'raw' => json_encode($data),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                foreach ($parsed['players'] as $player) {
                    foreach (['weapons', 'perks', 'raw'] as $key) {
                        $player[$key] = json_encode($player[$key]);
                    }
                    AnalyticsMatchPlayer::insertOrIgnore([
                        ...$player,
                        'analytics_match_id' => $parsed['match']['id'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Log::warning('Could not store end of match analytics: '.$e->getMessage());
        }
    }

    /**
     * The host sends the analytics for everyone in the match. Accept them from the host of a known match,
     * or, once the match is archived, from a player of it. Cached, a match sends many batches.
     */
    public static function canReport(User $user, string $matchId): bool
    {
        return Cache::remember('analytics-can-report:'.$matchId.':'.$user->id, 600, function () use ($user, $matchId) {
            $game = Game::find($matchId);
            if ($game !== null) {
                return $game->creator_user_id === $user->id;
            }

            return ArchivedPlayerProgression::archivedPlayerExists($matchId, $user->id);
        });
    }
}
