<?php

namespace App\Models\Admin\Analytics;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A raw gm_* event with its map position. Pruned by the daily model:prune after RETENTION_DAYS.
 */
class AnalyticsEvent extends Model
{
    use MassPrunable;

    public const RETENTION_DAYS = 90;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'data' => 'array',
        'event_time' => 'datetime',
    ];

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(static::RETENTION_DAYS));
    }
}
