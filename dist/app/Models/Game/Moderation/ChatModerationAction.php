<?php

namespace App\Models\Game\Moderation;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * History of what moderators did about a flagged chat message or player.
 */
class ChatModerationAction extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'warning' => 'Warning sent',
        'chat-mute' => 'Chat muted',
        'unmute' => 'Chat mute lifted',
        'temporary-ban' => 'Temporary ban',
        'permanent-ban' => 'Permanent ban',
        'false-positive' => 'False positive',
        'none' => 'No action',
        'reopen' => 'Reopened',
        'report-dismissed' => 'Report closed without action',
    ];

    protected $fillable = [
        'chat_filter_case_id',
        'bad_chat_message_id',
        'user_id',
        'admin_id',
        'action',
        'details',
    ];

    protected $casts = [
        'details' => 'array',
        'created_at' => 'datetime',
    ];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function label(): string
    {
        return self::LABELS[$this->action] ?? $this->action;
    }
}
