<?php

namespace App\Models\Admin\Analytics;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Character, powers, perks and cosmetics a player went into a match with (gm_player_loadout_completed).
 */
class AnalyticsLoadout extends Model
{
    protected $guarded = [];

    protected $casts = [
        'powers' => 'array',
        'perks' => 'array',
        'cosmetics' => 'array',
    ];

    public function analyticsMatch(): BelongsTo
    {
        return $this->belongsTo(AnalyticsMatch::class);
    }
}
