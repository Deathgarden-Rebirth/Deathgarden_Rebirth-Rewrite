<?php

namespace App\Models\User;

use App\Http\Middleware\RejectBannedPlayers;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @mixin IdeHelperBan
 */
class Ban extends Model
{
    use HasFactory;

    protected $casts = [
        'start_date' => 'datetime',
        'end_date' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        // A new, changed or removed ban takes effect for running games right away
        static::saved(fn (Ban $ban) => RejectBannedPlayers::forget($ban->user_id));
        static::deleted(fn (Ban $ban) => RejectBannedPlayers::forget($ban->user_id));
    }
}
