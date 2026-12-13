<?php

namespace App\Models\Game\Moderation;

use Illuminate\Database\Eloquent\Model;

/**
 * The inbox summary a player got for the blocked chat messages of one match (one per match and player).
 */
class ChatFilterSummary extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'match_id',
        'user_id',
        'inbox_message_id',
        'blocked_messages',
    ];
}
