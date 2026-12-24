<?php

namespace App\Models\Game\Events;

use App\Enums\Game\RewardType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One reward of a track.
 *
 * @property int $id
 * @property int $game_event_page_id
 * @property int $position over the whole track, starting at 1
 * @property RewardType $reward_type
 * @property string $reward_id CurrencyA/B/C or the uuid of a catalog item
 * @property int $amount
 * @property int $required_xp from the previous tier to this one
 */
class GameEventTier extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'reward_type' => RewardType::class,
        'position' => 'integer',
        'amount' => 'integer',
        'required_xp' => 'integer',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(GameEvent::class, 'game_event_id');
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(GameEventPage::class, 'game_event_page_id');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(GameEventClaim::class);
    }
}
