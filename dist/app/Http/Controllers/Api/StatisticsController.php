<?php

namespace App\Http\Controllers\Api;

use App\Enums\Game\Matchmaking\MatchmakingSide;
use App\Enums\Game\Matchmaking\MatchStatus;
use App\Http\Controllers\Api\Player\PresenceController;
use App\Http\Controllers\Controller;
use App\Enums\Game\ExperienceEventType;
use App\Http\Responses\Api\Statistics\MatchBonusesResponse;
use App\Http\Responses\Api\Statistics\OnlinePlayersResponse;
use App\Models\Admin\MatchBonusSchedule;
use App\Models\Admin\LauncherMessage;
use App\Models\Admin\LauncherRelease;
use App\Models\Game\Matchmaking\QueuedPlayer;
use DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Response;

class StatisticsController extends Controller
{
    // Renamed from 'online-players-response' so entries cached by the old code (whole JsonResponse) are not read
    const CACHE_KEY = 'online-players-counts-v2';

    public function getOnlinePlayers()
    {
        return Response::json(new OnlinePlayersResponse(...array_values(static::onlineCounts())));
    }

    /**
     * Player counts shown in the game's matchmaking screen and on the website, cached for 10 seconds.
     * Only plain values are cached: objects must be allow-listed in cache.serializable_classes to unserialize.
     *
     * @return array{queuedRunners: int, queuedHunters: int, inGamePlayers: int, onlinePlayers: int}
     */
    public static function onlineCounts(): array
    {
        [$queuedRunners, $queuedHunters, $inGamePlayers, $onlinePlayers] = Cache::remember(static::CACHE_KEY, 10, function () {
            $queuedHunters = QueuedPlayer::whereSide(MatchmakingSide::Hunter)->count();
            $queuedRunners = QueuedPlayer::whereSide(MatchmakingSide::Runner)->count();
            $inGamePlayers = DB::table('game_user')
                ->join('games', 'game_user.game_id', '=', 'games.id')
                ->whereIn('games.status', [
                    MatchStatus::Closed,
                    MatchStatus::Opened,
                    MatchStatus::Created,
                ])->count();
            $onlinePlayers = PresenceController::onlineCount();

            return [$queuedRunners, $queuedHunters, $inGamePlayers, $onlinePlayers];
        });

        return [
            'queuedRunners' => (int) $queuedRunners,
            'queuedHunters' => (int) $queuedHunters,
            'inGamePlayers' => (int) $inGamePlayers,
            'onlinePlayers' => (int) $onlinePlayers,
        ];
    }

    /**
     * XP and currency multipliers that apply to a match started now, for the game's matchmaking screen.
     * The multiplier models are cached already, so this is computed on every request (endsIn stays exact).
     * endsIn/endsAt describe the configured end time, when the multipliers are reset to 1.
     */
    public function getMatchBonuses()
    {
        // Resets the multipliers first when the end time has passed
        MatchBonusSchedule::expireIfDue();
        $schedule = MatchBonusSchedule::get();
        $currency = fn (string $field): float => MatchBonusSchedule::currencyMultiplier($field);
        $xp = fn (ExperienceEventType $type): float => MatchBonusSchedule::experienceMultiplier($type);

        $values = [
            'iron' => $currency('currencyA'),
            'bloodCells' => $currency('currencyB'),
            'inkCells' => $currency('currencyC'),
            'xpConstructDefeats' => $xp(ExperienceEventType::ConstructDefeats),
            'xpDowning' => $xp(ExperienceEventType::Downing),
            'xpDrones' => $xp(ExperienceEventType::Drones),
            'xpExecution' => $xp(ExperienceEventType::Execution),
            'xpGardenFinale' => $xp(ExperienceEventType::GardenFinale),
            'xpHacking' => $xp(ExperienceEventType::Hacking),
            'xpHunterClose' => $xp(ExperienceEventType::HunterClose),
            'xpResources' => $xp(ExperienceEventType::Resources),
            'xpTeamActions' => $xp(ExperienceEventType::TeamActions),
        ];
        $isBonus = fn (float $v): bool => abs($v - 1.0) > 0.0001;
        $currencyActive = collect($values)->only(['iron', 'bloodCells', 'inkCells'])->contains($isBonus);
        $xpActive = collect($values)->except(['iron', 'bloodCells', 'inkCells'])->contains($isBonus);
        $active = $currencyActive || $xpActive;
        $hasEnd = $active && $schedule->endsAt !== null;

        return Response::json(new MatchBonusesResponse(...[
            'active' => $active,
            'currencyActive' => $currencyActive,
            'xpActive' => $xpActive,
            'endsIn' => $hasEnd ? max(0, $schedule->endsAt - now()->getTimestamp()) : -1,
            'endsAt' => $hasEnd ? now()->setTimestamp($schedule->endsAt)->toIso8601String() : null,
            ...$values,
        ]));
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
