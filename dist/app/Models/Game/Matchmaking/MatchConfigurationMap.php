<?php

namespace App\Models\Game\Matchmaking;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One map a match configuration can be played on.
 *
 * @property int $id
 * @property int $match_configuration_id
 * @property int $arena_map_id
 * @property string $asset_path match configuration asset of the game that plays this mode on exactly this map
 * @property int $weight how often the map is offered in the vote compared to the others, 0: never
 */
class MatchConfigurationMap extends Model
{
    protected $fillable = ['match_configuration_id', 'arena_map_id', 'asset_path', 'weight'];

    protected $casts = [
        'weight' => 'integer',
    ];

    public function matchConfiguration(): BelongsTo
    {
        return $this->belongsTo(MatchConfiguration::class);
    }

    public function map(): BelongsTo
    {
        return $this->belongsTo(ArenaMap::class, 'arena_map_id');
    }
}
