<?php

namespace App\Models\Game\Events;

use Illuminate\Database\Eloquent\Model;

/**
 * Event experience of a player on an event pass.
 *
 * @property int $game_event_id
 * @property int $player_data_id
 * @property int $xp
 */
class GameEventProgress extends Model
{
    protected $table = 'game_event_progress';

    protected $guarded = ['id'];

    protected $casts = ['xp' => 'integer'];
}
