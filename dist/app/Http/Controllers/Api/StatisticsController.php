<?php

namespace App\Http\Controllers\Api;

use App\Enums\Game\Matchmaking\MatchmakingSide;
use App\Enums\Game\Matchmaking\MatchStatus;
use App\Http\Controllers\Controller;
use App\Http\Responses\Api\Statistics\OnlinePlayersResponse;
use App\Models\Admin\LauncherMessage;
use App\Models\Admin\LauncherRelease;
use App\Models\Game\Matchmaking\QueuedPlayer;
use DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Response;

class StatisticsController extends Controller
{
    // Renamed from 'online-players-response' so entries cached by the old code (whole JsonResponse) are not read
    const CACHE_KEY = 'online-players-counts';

    public function getOnlinePlayers()
    {
        // Only plain values are cached: objects must be allow-listed in cache.serializable_classes to unserialize
        $counts = Cache::remember(static::CACHE_KEY, 10, function () {
            $queuedHunters = QueuedPlayer::whereSide(MatchmakingSide::Hunter)->count();
            $queuedRunners = QueuedPlayer::whereSide(MatchmakingSide::Runner)->count();
            $inGamePlayers = DB::table('game_user')
                ->join('games', 'game_user.game_id', '=', 'games.id')
                ->whereIn('games.status', [
                    MatchStatus::Closed,
                    MatchStatus::Opened,
                    MatchStatus::Created,
                ])->count();

            return [$queuedRunners, $queuedHunters, $inGamePlayers];
        });

        return Response::json(new OnlinePlayersResponse(...$counts));
    }

    /**
     * Legacy endpoint for launchers that predate the signed update manifest: they compare this version and send players to the download page.
     */
    public function getLauncherVersion(): ?string
    {
        return json_encode(LauncherRelease::current()?->version);
    }

    public function getLauncherMessage(): ?string
    {
        return json_encode(LauncherMessage::getMessage());
    }
}
