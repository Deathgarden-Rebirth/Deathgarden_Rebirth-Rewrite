<?php

namespace App\Models\Admin\Analytics;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Summary of one match, from the host's EndOfMatchMetric.
 */
class AnalyticsMatch extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'exit_opened' => 'boolean',
        'objectives_completed' => 'boolean',
        'raw' => 'array',
    ];

    public function players(): HasMany
    {
        return $this->hasMany(AnalyticsMatchPlayer::class);
    }

    public function loadouts(): HasMany
    {
        return $this->hasMany(AnalyticsLoadout::class);
    }
}
