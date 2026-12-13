<?php

namespace App\Services\Moderation;

use App\Models\Admin\BadChatMessage;
use App\Models\Game\Moderation\ChatModerationAction;
use App\Models\Game\Moderation\ChatMute;
use App\Models\User\Ban;
use App\Models\User\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What the consequence presets of the Chat Profanity Alarm do. Every action is kept in the history.
 */
class ChatConsequences
{
    // Bans have an end date, a permanent one simply ends far in the future
    public const PERMANENT_BAN_YEARS = 100;

    public function __construct(private readonly ModerationInbox $inbox) {}

    public function warn(BadChatMessage $message, User $admin): ChatModerationAction
    {
        $quote = ModerationInbox::maskMatches($message->message, $message->matches ?? []);
        $inboxMessage = $this->inbox->sendWarning($message->user_id, $quote, $message->type === BadChatMessage::TYPE_USERNAME);

        return $this->record('warning', $message->user_id, $admin, $message, ['inbox_message_id' => $inboxMessage->id]);
    }

    public function mute(string $userId, Carbon $until, ?string $reason, User $admin, ?BadChatMessage $message = null): ChatMute
    {
        return DB::transaction(function () use ($userId, $until, $reason, $admin, $message) {
            $mute = ChatMute::create([
                'user_id' => $userId,
                'muted_until' => $until,
                'reason' => $reason,
                'created_by' => $admin->id,
                'bad_chat_message_id' => $message?->id,
            ]);

            $inboxMessage = $this->inbox->sendMute($userId, $until);

            $this->record('chat-mute', $userId, $admin, $message, [
                'chat_mute_id' => $mute->id,
                'until' => $until->toIso8601String(),
                'inbox_message_id' => $inboxMessage->id,
            ]);

            return $mute;
        });
    }

    public function unmute(ChatMute $mute, User $admin): void
    {
        DB::transaction(function () use ($mute, $admin) {
            $mute->lifted_at = Carbon::now();
            $mute->lifted_by = $admin->id;
            $mute->save();

            $inboxMessage = $this->inbox->sendUnmute($mute->user_id);

            $this->record('unmute', $mute->user_id, $admin, null, [
                'chat_mute_id' => $mute->id,
                'inbox_message_id' => $inboxMessage->id,
            ]);
        });
    }

    /**
     * Uses the normal ban system; the game shows the reason on its ban screen, so there is no inbox message.
     *
     * @param  Carbon|null  $until  Null for a permanent ban
     */
    public function ban(BadChatMessage $message, ?Carbon $until, string $reason, User $admin): Ban
    {
        return DB::transaction(function () use ($message, $until, $reason, $admin) {
            $ban = new Ban();
            $ban->user_id = $message->user_id;
            $ban->ban_reason = $reason;
            $ban->start_date = Carbon::now();
            $ban->end_date = $until ?? Carbon::now()->addYears(self::PERMANENT_BAN_YEARS);
            $ban->save();

            $this->record($until === null ? 'permanent-ban' : 'temporary-ban', $message->user_id, $admin, $message, [
                'ban_id' => $ban->id,
                'until' => $until?->toIso8601String(),
            ]);

            return $ban;
        });
    }

    public static function defaultBanReason(BadChatMessage $message): string
    {
        return $message->match_id !== null
            ? "Chat: offensive language (match {$message->match_id})"
            : ($message->type === BadChatMessage::TYPE_USERNAME ? 'Offensive player name' : 'Chat: offensive language');
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public function record(string $action, string $userId, ?User $admin, ?BadChatMessage $message = null, array $details = []): ChatModerationAction
    {
        return ChatModerationAction::create([
            'bad_chat_message_id' => $message?->id,
            'user_id' => $userId,
            'admin_id' => $admin?->id,
            'action' => $action,
            'details' => $details === [] ? null : $details,
        ]);
    }
}
