<?php

namespace App\Models\Game\Matchmaking;

use App\Classes\Frontend\ChatMessage;
use App\Classes\Matchmaking\MatchmakingPlayerCount;
use App\Classes\Matchmaking\WorldFileStore;
use App\Enums\Game\Characters;
use App\Enums\Game\CharacterState;
use App\Enums\Game\Faction;
use App\Enums\Game\Matchmaking\MatchmakingSide;
use App\Enums\Game\Matchmaking\MatchStatus;
use App\Http\Controllers\Api\ModerationController;
use App\Http\Requests\Api\Matchmaking\PlayerEndOfMatchRequest;
use App\Models\Admin\Archive\ArchivedGame;
use App\Models\Admin\Archive\ArchivedPlayerProgression;
use App\Models\Game\Moderation\MatchChatMessage;
use App\Models\User\User;
use App\Services\Moderation\ChatFilterSummaries;
use Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Response;

/**
 * @mixin IdeHelperGame
 */
class Game extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'status',
        'creator_user_id',
    ];

    protected $casts = [
        'status' => MatchStatus::class,
        'vote_candidates' => 'array',
        'vote_result' => 'array',
        'vote_ends_at' => 'datetime',
        'vote_release_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function matchConfiguration(): BelongsTo
    {
        return $this->belongsTo(MatchConfiguration::class);
    }

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('side')->withTimestamps();
    }

    /**
     * The map the players voted for. Null without a map vote: the game then picks the map itself.
     */
    public function arenaMap(): BelongsTo
    {
        return $this->belongsTo(ArenaMap::class);
    }

    /**
     * The match configuration asset the game loads: the one of the voted map, or the configuration's own.
     */
    public function matchAssetPath(): ?string
    {
        return $this->match_asset_path ?? $this->matchConfiguration?->asset_path;
    }

    public function addQueuedPlayer(QueuedPlayer $player): void
    {
        DB::transaction(function () use ($player){
            $this->players()->attach($player->user, ['side' => $player->side->value]);

            foreach ($player->followingUsers as $followingUser) {
                $this->players()->attach($followingUser->user, ['side' => $followingUser->side->value]);
                $followingUser->delete();
            }

            $player->delete();
        });
    }

    public function determineHost(): void
    {
        $hunter = $this->players()->firstWhere('side', '=', MatchmakingSide::Hunter->value);
        $this->creator()->associate($hunter);
        $this->save();
    }

    /**
     * Get the number of needed players to fill the game.
     *
     * @return MatchmakingPlayerCount
     */
    public function remainingPlayerCount(): MatchmakingPlayerCount
    {
        $players = $this->players;
        $currentHunterCount = 0;
        $currentRunnerCount = 0;

        foreach ($players as $player) {
            if($player->pivot->side === MatchmakingSide::Hunter->value)
                ++$currentHunterCount;
            else
                ++$currentRunnerCount;
        }

        $config = $this->matchConfiguration;

        if($config === null)
            return new MatchmakingPlayerCount();

        return new MatchmakingPlayerCount(
            $config->hunters - $currentHunterCount,
            $config->runners - $currentRunnerCount,
        );
    }

    protected static function booted(): void
    {
        // The match is over: the world the host shared for it is not needed anymore
        static::deleted(fn (Game $game) => WorldFileStore::deleteForMatch($game->id));
    }

    public function archiveGame(Faction $dominantFaction): void
    {
        WorldFileStore::deleteForMatch($this->id);

        $archived = new ArchivedGame();
        $archived->id = $this->id;
        $archived->dominant_faction = $dominantFaction;
        // Game mode and match size for Match Analytics, the game row itself is deleted after the match
        $archived->match_configuration_id = $this->matchConfiguration?->id;
        $archived->match_configuration = $this->matchConfiguration?->name;
        $archived->hunters = $this->matchConfiguration?->hunters;
        $archived->runners = $this->matchConfiguration?->runners;
        if ($this->arena_map_id !== null)
            $archived->arena_map = $this->arenaMap?->name;

        $archived->chat_messages = Cache::get(ModerationController::CHAT_CACHE_KEY . $this->id, []);
        // The cache forgets the chat 30 minutes after the last message, the stored messages don't
        if (empty($archived->chat_messages)) {
            $archived->chat_messages = MatchChatMessage::where('match_id', $this->id)
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->map(fn (MatchChatMessage $message) => new ChatMessage($this->id, (string) $message->user_id, $message->created_at, $message->message))
                ->all();
        }

        $archived->save();

        // The match is over: tell the players whose chat messages were blocked (once per match and player)
        try {
            app(ChatFilterSummaries::class)->sendForMatch($this->id);
        } catch (\Throwable $e) {
            Log::error("Could not send the chat filter summaries of match {$this->id}: ".$e->getMessage(), ['exception' => $e]);
        }
    }
}
