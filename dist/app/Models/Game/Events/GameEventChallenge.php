<?php

namespace App\Models\Game\Events;

use App\Enums\Game\Faction;
use App\Models\Game\TimedChallenge;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A challenge of an event. The game plays its timed challenge (type Event), which exists while the event is released
 * or playtested. That one has no rewards of its own: the rewards are on the tiers and have to be claimed.
 *
 * @property int $id
 * @property int $position
 * @property string $blueprint_path
 * @property Faction $faction
 * @property int $completion_value
 * @property int|null $timed_challenge_id
 */
class GameEventChallenge extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'faction' => Faction::class,
        'position' => 'integer',
        'completion_value' => 'integer',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(GameEvent::class, 'game_event_id');
    }

    public function timedChallenge(): BelongsTo
    {
        return $this->belongsTo(TimedChallenge::class);
    }
}
