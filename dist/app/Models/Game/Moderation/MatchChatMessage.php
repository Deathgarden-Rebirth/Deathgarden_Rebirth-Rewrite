<?php

namespace App\Models\Game\Moderation;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One in-match chat message checked by the chat filter. Pruned by the daily model:prune after
 * config('moderation.match_chat_retention_days') days.
 */
class MatchChatMessage extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const BLOCKED_FILTER = 'filter';

    public const BLOCKED_MUTED = 'muted';

    protected $fillable = [
        'match_id',
        'user_id',
        'message',
        'blocked',
        'block_reason',
    ];

    protected $casts = [
        'blocked' => 'bool',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(max(1, (int) config('moderation.match_chat_retention_days', 90))));
    }
}
