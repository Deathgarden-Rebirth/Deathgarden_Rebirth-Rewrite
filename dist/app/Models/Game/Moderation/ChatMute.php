<?php

namespace App\Models\Game\Moderation;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * While active, every chat message of the player is answered "false" (not delivered).
 */
class ChatMute extends Model
{
    protected $fillable = [
        'user_id',
        'muted_until',
        'reason',
        'created_by',
        'bad_chat_message_id',
    ];

    protected $casts = [
        'muted_until' => 'datetime',
        'lifted_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('lifted_at')->where('muted_until', '>', now());
    }

    public function isActive(): bool
    {
        return $this->lifted_at === null && $this->muted_until->isFuture();
    }

    public static function activeFor(string $userId): ?ChatMute
    {
        return static::active()->where('user_id', $userId)->orderByDesc('muted_until')->first();
    }
}
