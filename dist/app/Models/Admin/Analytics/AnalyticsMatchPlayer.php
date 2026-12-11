<?php

namespace App\Models\Admin\Analytics;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One player's stats of a match, from the host's EndOfMatchMetric.
 */
class AnalyticsMatchPlayer extends Model
{
    protected $guarded = [];

    protected $casts = [
        'weapons' => 'array',
        'perks' => 'array',
        'raw' => 'array',
    ];

    public function analyticsMatch(): BelongsTo
    {
        return $this->belongsTo(AnalyticsMatch::class);
    }
}
