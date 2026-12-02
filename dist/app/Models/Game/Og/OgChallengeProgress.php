<?php

namespace App\Models\Game\Og;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $user_id
 * @property string $challenge_id
 * @property int $value
 * @property bool $completed
 * @property bool $rewards_claimed
 */
class OgChallengeProgress extends Model
{
    protected $table = 'og_challenge_progress';

    protected $fillable = ['user_id', 'challenge_id', 'value', 'completed', 'rewards_claimed'];

    protected $attributes = [
        'value' => 0,
        'completed' => false,
        'rewards_claimed' => false,
    ];

    protected $casts = [
        'completed' => 'boolean',
        'rewards_claimed' => 'boolean',
    ];

    public static function for(string $userId, string $challengeId): static
    {
        return static::firstOrNew(['user_id' => $userId, 'challenge_id' => $challengeId]);
    }

    /** Same JSON shape as the Bloodharvest ChallengeProgressionEntry. */
    public function toEntry(): array
    {
        return [
            'challengeId' => $this->challenge_id,
            'completed' => $this->completed,
            'value' => $this->value,
            'rewardsClaimed' => [],
        ];
    }
}
