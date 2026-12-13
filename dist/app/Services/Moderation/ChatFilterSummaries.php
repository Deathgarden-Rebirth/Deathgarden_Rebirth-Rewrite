<?php

namespace App\Services\Moderation;

use App\Models\Admin\Archive\ArchivedGame;
use App\Models\Admin\BadChatMessage;
use App\Models\Game\Moderation\ChatFilterSummary;
use App\Models\Game\Moderation\MatchChatMessage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * After a match, every player with blocked chat messages in it gets one inbox message listing the
 * (masked) blocked words. Sent once per match and player.
 */
class ChatFilterSummaries
{
    public function __construct(private readonly ModerationInbox $inbox) {}

    /**
     * @return int Summaries sent
     */
    public function sendForMatch(string $matchId): int
    {
        $userIds = $this->flaggedMessages()
            ->where('match_id', $matchId)
            ->distinct()
            ->pluck('user_id');

        $sent = 0;
        foreach ($userIds as $userId) {
            $sent += $this->sendFor($matchId, $userId) ? 1 : 0;
        }

        return $sent;
    }

    /**
     * Safety net for matches whose end was never reported: sends the summaries of matches that are
     * archived or had no chat for $delayMinutes. Only looks at the last $hours hours.
     *
     * @return int Summaries sent
     */
    public function sendPending(int $delayMinutes, int $hours = 24): int
    {
        $pairs = $this->flaggedMessages()
            ->where('created_at', '>=', Carbon::now()->subHours($hours))
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('chat_filter_summaries')
                ->whereColumn('chat_filter_summaries.match_id', 'bad_chat_messages.match_id')
                ->whereColumn('chat_filter_summaries.user_id', 'bad_chat_messages.user_id'))
            ->select('match_id', 'user_id')
            ->distinct()
            ->get();

        $sent = 0;
        foreach ($pairs->groupBy('match_id') as $matchId => $matchPairs) {
            if (! $this->matchIsOver($matchId, $delayMinutes)) {
                continue;
            }

            foreach ($matchPairs as $pair) {
                $sent += $this->sendFor($matchId, $pair->user_id) ? 1 : 0;
            }
        }

        return $sent;
    }

    /**
     * @return bool Whether a summary was sent (false when it was sent before or there is nothing to send)
     */
    public function sendFor(string $matchId, string $userId): bool
    {
        $messages = $this->flaggedMessages()->where('match_id', $matchId)->where('user_id', $userId)->get();
        if ($messages->isEmpty()) {
            return false;
        }

        try {
            DB::transaction(function () use ($matchId, $userId, $messages) {
                // The unique (match, user) row is created first, so a second run fails here and sends nothing
                $summary = ChatFilterSummary::create([
                    'match_id' => $matchId,
                    'user_id' => $userId,
                    'blocked_messages' => $messages->count(),
                ]);

                $summary->inbox_message_id = $this->inbox->sendChatFilterSummary($userId, $this->maskedTerms($messages->all()))->id;
                $summary->save();
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        } catch (Throwable $e) {
            Log::error("Could not send the chat filter summary of match {$matchId} to {$userId}: ".$e->getMessage(), ['exception' => $e]);

            return false;
        }

        return true;
    }

    /**
     * Matched words, masked and counted, one entry per word list entry.
     *
     * @param  list<BadChatMessage>  $messages
     * @return array<string, int>
     */
    public function maskedTerms(array $messages): array
    {
        $terms = [];
        $labels = [];

        foreach ($messages as $message) {
            foreach ($message->matches ?? [] as $match) {
                if (! (ProfanityCategory::tryFrom($match['category'] ?? '')?->blocks() ?? false)) {
                    continue;
                }

                $key = ($match['language'] ?? '').'|'.($match['term'] ?? '');
                $labels[$key] ??= ModerationInbox::mask(mb_strtolower($match['text'] ?? $match['term'] ?? '', 'UTF-8'));
                $terms[$key] = ($terms[$key] ?? 0) + 1;
            }
        }

        $result = [];
        foreach ($terms as $key => $count) {
            $result[$labels[$key]] = ($result[$labels[$key]] ?? 0) + $count;
        }

        return $result === [] ? ['(offensive language)' => count($messages)] : $result;
    }

    private function matchIsOver(string $matchId, int $delayMinutes): bool
    {
        if (ArchivedGame::archivedGameExists($matchId)) {
            return true;
        }

        $lastMessage = MatchChatMessage::where('match_id', $matchId)->max('created_at')
            ?? BadChatMessage::where('match_id', $matchId)->max('created_at');

        return $lastMessage !== null && Carbon::parse($lastMessage)->lt(Carbon::now()->subMinutes($delayMinutes));
    }

    private function flaggedMessages()
    {
        // Player names and messages from before the filter stored its matches don't count
        return BadChatMessage::query()
            ->where('type', BadChatMessage::TYPE_CHAT)
            ->whereNotNull('match_id')
            ->whereNotNull('matches');
    }
}
