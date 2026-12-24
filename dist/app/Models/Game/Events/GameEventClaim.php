<?php

namespace App\Models\Game\Events;

use App\Enums\Game\RewardType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reward a player got from a tier, claimed in the game or sent to the inbox after the event.
 *
 * @property int $game_event_tier_id
 * @property int $player_data_id
 * @property RewardType $reward_type
 * @property string $reward_id
 * @property int $amount
 * @property bool $compensated currency instead of an item the player already owned
 * @property bool $mailed
 */
class GameEventClaim extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'reward_type' => RewardType::class,
        'amount' => 'integer',
        'compensated' => 'boolean',
        'mailed' => 'boolean',
    ];

    public function tier(): BelongsTo
    {
        return $this->belongsTo(GameEventTier::class, 'game_event_tier_id');
    }
}
