<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PresenceController extends Controller
{
    /**
     * A player counts as online while heartbeats keep coming. The game sends one about every 30 seconds,
     * so this allows one lost heartbeat before a crashed or closed game drops out of the count.
     */
    const ONLINE_SECONDS = 75;

    /**
     * POST api/v1/me/richPresence, sent by the game about every 30 seconds:
     * {"online": true, "userType": "player", "gameState": "LockerRoom"|"Arena", "gameVersion": "te"}
     */
    public function update(Request $request)
    {
        $userId = Auth::id();

        if ($userId !== null) {
            if ($request->input('online', true) === false) {
                DB::table('player_presences')->where('user_id', $userId)->delete();
            } else {
                DB::table('player_presences')->upsert([
                    'user_id' => $userId,
                    'game_state' => mb_substr((string) $request->input('gameState', ''), 0, 32) ?: null,
                    'game_version' => mb_substr((string) $request->input('gameVersion', ''), 0, 32) ?: null,
                    'last_seen_at' => Carbon::now(),
                ], ['user_id'], ['game_state', 'game_version', 'last_seen_at']);
            }
        }

        return response('', 200);
    }

    public static function onlineCount(): int
    {
        try {
            return DB::table('player_presences')
                ->where('last_seen_at', '>=', Carbon::now()->subSeconds(static::ONLINE_SECONDS))
                ->count();
        } catch (QueryException) {
            // Table not migrated yet: report nobody instead of breaking the online-players endpoint
            return 0;
        }
    }
}
