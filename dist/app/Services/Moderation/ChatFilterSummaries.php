<?php

namespace App\Services\Moderation;

use App\Models\Admin\Archive\ArchivedGame;
use App\Models\Admin\BadChatMessage;
use App\Models\Admin\ChatFilterCase;
use App\Models\Game\Moderation\ChatFilterSummary;
use App\Models\Game\Moderation\MatchChatMessage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * When a match is over, the blocked chat messages of every player in it become one Chat Profanity Alarm
 * case, and the player gets one inbox summary of the (masked) blocked words. Once per match and player.
 */
class ChatFilterSummaries
{
    public function __construct(private readonly ModerationInbox $inbox) {}

    /**
     * @return int Cases opened
     */
    public function sendForMatch(string $matchId): int
    {
        $userIds = $this->uncasedMessages()
            ->where('match_id', $matchId)
            ->distinct()
            ->pluck('user_id');

        $opened = 0;
        foreach ($userIds as $userId) {
            $opened += $this->sendFor($matchId, $userId) ? 1 : 0;
        }

        return $opened;
    }

    /**
     * Safety net for matches whose end was never reported: handles matches that are archived or had
     * no chat for $delayMinutes. Only looks at the last $hours hours.
     *
     * @return int Cases opened
     */
    public function sendPending(int $delayMinutes, int $hours = 24): int
    {
        $pairs = $this->uncasedMessages()
            ->where('created_at', '>=', Carbon::now()->subHours($hours))
            ->select('match_id', 'user_id')
            ->distinct()
            ->get();

        $opened = 0;
        foreach ($pairs->groupBy('match_id') as $matchId => $matchPairs) {
            if (! $this->matchIsOver($matchId, $delayMinutes)) {
                continue;
            }

            foreach ($matchPairs as $pair) {
                $opened += $this->sendFor($matchId, $pair->user_id) ? 1 : 0;
            }
        }

        return $opened;
    }

    /**
     * Opens the case of a player in a finished match and sends the summary. Messages flagged after the
     * case was opened are added to it without a second summary.
     *
     * @return bool Whether a new case was opened
     */
    public function sendFor(string $matchId, string $userId): bool
    {
        try {
            return DB::transaction(function () use ($matchId, $userId) {
                $messages = $this->uncasedMessages()->where('match_id', $matchId)->where('user_id', $userId)->lockForUpdate()->get();
                if ($messages->isEmpty()) {
                    return false;
                }

                $case = ChatFilterCase::where('match_id', $matchId)->where('user_id', $userId)->first();
                $isNew = $case === null;

                if ($isNew) {
                    $case = new ChatFilterCase(['match_id' => $matchId, 'user_id' => $userId, 'host_user_id' => $messages->first()->host_user_id]);
                    $case->status = ChatFilterCase::STATUS_OPEN;
                    $case->handled = false;
                    $case->opened_at = Carbon::now();
                    $case->save();
                }

                BadChatMessage::whereIn('id', $messages->pluck('id'))->update(['case_id' => $case->id]);
                $case->refreshFromMessages();
                $case->save();

                if ($isNew && ! ChatFilterSummary::where('match_id', $matchId)->where('user_id', $userId)->exists()) {
                    $summary = ChatFilterSummary::create([
                        'match_id' => $matchId,
                        'user_id' => $userId,
                        'blocked_messages' => $case->hit_count,
                    ]);
                    $summary->inbox_message_id = $this->inbox->sendChatFilterSummary($userId, self::maskedTerms($case))->id;
                    $summary->save();
                }

                return $isNew;
            });
        } catch (UniqueConstraintViolationException) {
            // Another run opened the case at the same moment
            return false;
        } catch (Throwable $e) {
            Log::error("Could not open the chat filter case of match {$matchId} for {$userId}: ".$e->getMessage(), ['exception' => $e]);

            return false;
        }
    }

    /**
     * The case's matched words, masked and counted.
     *
     * @return array<string, int>
     */
    public static function maskedTerms(ChatFilterCase $case): array
    {
        $result = [];
        foreach ($case->terms ?? [] as $term) {
            $label = ModerationInbox::mask($term['text'] !== '' ? $term['text'] : $term['term']);
            $result[$label] = ($result[$label] ?? 0) + (int) $term['count'];
        }

        return $result === [] ? ['(offensive language)' => max(1, (int) $case->hit_count)] : $result;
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

    private function uncasedMessages()
    {
        // Player name flags stay single entries
        return BadChatMessage::query()
            ->where('type', BadChatMessage::TYPE_CHAT)
            ->whereNotNull('match_id')
            ->whereNull('case_id');
    }
}
