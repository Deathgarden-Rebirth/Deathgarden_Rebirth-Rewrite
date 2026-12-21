<?php

namespace App\Models\Game;

use App\Enums\Game\ChallengeType;
use App\Enums\Game\Faction;
use App\Enums\Game\RewardType;
use App\Http\Responses\Api\General\Reward;
use App\Models\User\PlayerData;
use Carbon\Carbon;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @mixin IdeHelperTimedChallenge
 */
class TimedChallenge extends Model
{
    protected $casts = [
        'type' => ChallengeType::class,
        'faction' => Faction::class,
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'rewards' => 'array',
    ];

    protected static function booted(): void
    {
        // One Daily and one Weekly per faction and start day: the unique index over type, faction and slot
        // refuses a second one. Event challenges have no slot, several of them may start at the same time.
        static::saving(function (TimedChallenge $challenge) {
            $challenge->slot = in_array($challenge->type, [ChallengeType::Daily, ChallengeType::Weekly], true) && $challenge->start_time !== null
                ? $challenge->start_time->format('Y-m-d')
                : null;
        });
    }

    public function getProgressForPlayer(int $playerDataId): int
    {
        $foundProgress = $this->playerData()->where('id', '=', $playerDataId)->first();

        if ($foundProgress !== null)
            return $foundProgress->pivot->progress;

        // We create challange relation and just return 0 since you cannot have progress for the challenge we just linked.
        $this->playerData()->attach($playerDataId);
        return 0;
    }

    public function hasPlayerClaimed(int $playerDataId): bool {
        $foundPlayerData = $this->playerData()->where('id', '=', $playerDataId)->first();

        if ($foundPlayerData !== null)
            return $foundPlayerData->pivot->claimed;

        return false;
    }

    /**
     * @return Reward[]
     */
    public function getRewards(): array {
        if ($this->rewards === null)
            return [];

        $result = [];
        foreach ($this->rewards as $reward) {
            $result[] = new Reward(
                RewardType::tryFrom($reward['type']),
                $reward['amount'],
                $reward['id'],
            );
        }

        return $result;
    }

    public function playerData(): BelongsToMany
    {
        return $this->belongsToMany(PlayerData::class)->withPivot(['progress', 'claimed']);
    }

    public static function currentChallenges(): Eloquent|Builder {
        $now = Carbon::now();

        return static::where('start_time', '<=', $now)
            ->where('end_time', '>', $now);
    }
}
