<?php

namespace App\Services\Moderation;

use App\Models\Game\Inbox\InboxMessage;
use Illuminate\Support\Carbon;

/**
 * Inbox messages the moderation sends to players (chat filter summaries, warnings, mutes).
 * Offensive words are masked ("n*****") so the inbox never shows them in full.
 */
class ModerationInbox
{
    public const SIGNATURE = 'The Deathgarden: Rebirth Team';

    // Players asked to tell automatic messages apart from personal ones
    public const AUTOMATED = 'This is an automated message.';

    public const AUTOMATED_AFTER_REVIEW = 'This is an automated message sent after a review by our moderation team.';

    // The game shows the body in a small panel, keep quoted text short.
    private const MAX_QUOTE_LENGTH = 120;

    public function send(string $userId, string $title, string $body): InboxMessage
    {
        // inbox_messages is unique per user and received second
        $received = Carbon::now()->startOfSecond();
        while (InboxMessage::where('user_id', $userId)->where('received', $received->toDateTimeString())->exists()) {
            $received->addSecond();
        }

        $message = new InboxMessage();
        $message->user_id = $userId;
        $message->received = $received;
        $message->title = $title;
        $message->body = $body;
        $message->flag = 'NEW';
        $message->tag = (string) config('moderation.inbox_tag', 'Moderation');
        $message->claimable = [];
        $message->save();

        return $message;
    }

    /**
     * @param  array<string, int>  $maskedTerms  Masked term => times blocked
     */
    public function sendChatFilterSummary(string $userId, array $maskedTerms): InboxMessage
    {
        return $this->send($userId, 'Chat filter notice', $this->body([
            'Some of your chat messages in your last match were blocked by the chat filter and were not delivered to the other players.',
            'Blocked: '.self::formatTerms($maskedTerms),
            'Please keep the chat respectful. Repeated offensive language may lead to temporary suspensions.',
        ], self::AUTOMATED));
    }

    /**
     * @param  array<string, int>  $maskedTerms  Masked term => times blocked
     */
    public function sendCaseWarning(string $userId, array $maskedTerms, Carbon $matchTime): InboxMessage
    {
        return $this->send($userId, 'Official warning', $this->body([
            'A moderator has reviewed your chat in the match on '.self::formatTime($matchTime).' and issues you an official warning for offensive language.',
            'Blocked: '.self::formatTerms($maskedTerms),
            'Further violations may lead to temporary suspensions.',
        ]));
    }

    public function sendWarning(string $userId, string $maskedQuote, bool $isPlayerName): InboxMessage
    {
        return $this->send($userId, 'Official warning', $this->body([
            $isPlayerName
                ? 'A moderator has reviewed your player name and issues you an official warning for offensive language.'
                : 'A moderator has reviewed one of your chat messages and issues you an official warning for offensive language.',
            ($isPlayerName ? 'Player name' : 'Message').': "'.$this->shorten($maskedQuote).'"',
            'Further violations may lead to temporary suspensions.',
        ]));
    }

    /**
     * Official warning after a player report was reviewed. Names no reporter.
     */
    public function sendReportWarning(string $userId, string $reason, ?Carbon $matchTime): InboxMessage
    {
        return $this->send($userId, 'Official warning', $this->body([
            $matchTime === null
                ? 'A moderator has reviewed reports about you and issues you an official warning.'
                : 'A moderator has reviewed reports about your behaviour in the match on '.self::formatTime($matchTime).' and issues you an official warning.',
            'Reason: '.$reason,
            'Further violations may lead to temporary suspensions.',
        ]));
    }

    public function sendMute(string $userId, Carbon $until): InboxMessage
    {
        return $this->send($userId, 'Chat restricted', $this->body([
            'A moderator has restricted your chat because of offensive language. Your chat messages will not be delivered to other players until '.self::formatTime($until).'.',
            'Further violations may lead to temporary suspensions.',
        ]));
    }

    public function sendUnmute(string $userId): InboxMessage
    {
        return $this->send($userId, 'Chat restriction lifted', $this->body([
            'A moderator has lifted your chat restriction. Your chat messages are delivered again.',
        ], self::AUTOMATED_AFTER_REVIEW, false));
    }

    /**
     * @param  array<string, int>  $maskedTerms
     */
    public static function formatTerms(array $maskedTerms): string
    {
        return implode(', ', array_map(
            fn (string $term, int $count) => $count > 1 ? "{$term} ({$count}x)" : $term,
            array_keys($maskedTerms),
            $maskedTerms,
        ));
    }

    public static function formatTime(Carbon $time): string
    {
        return $time->copy()->utc()->format('Y-m-d H:i').' UTC';
    }

    /**
     * Keeps the first character of every word: "kill yourself" => "k*** y*******".
     */
    public static function mask(string $text): string
    {
        $words = preg_split('/(\s+)/u', trim($text), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];

        return implode('', array_map(function (string $word) {
            if ($word === '' || preg_match('/^\s+$/u', $word) === 1) {
                return $word;
            }

            $chars = mb_str_split($word, 1, 'UTF-8');

            return $chars[0].str_repeat('*', count($chars) - 1);
        }, $words));
    }

    /**
     * The message with every matched part masked.
     *
     * @param  list<array{start?: int, length?: int}>  $matches
     */
    public static function maskMatches(string $message, array $matches): string
    {
        $chars = mb_str_split($message, 1, 'UTF-8');

        foreach ($matches as $match) {
            $start = (int) ($match['start'] ?? -1);
            $length = (int) ($match['length'] ?? 0);
            if ($start < 0 || $length <= 0) {
                continue;
            }

            $masked = mb_str_split(self::mask(implode('', array_slice($chars, $start, $length))), 1, 'UTF-8');
            foreach ($masked as $offset => $char) {
                if (isset($chars[$start + $offset])) {
                    $chars[$start + $offset] = $char;
                }
            }
        }

        return implode('', $chars);
    }

    private function shorten(string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        return mb_strlen($text, 'UTF-8') > self::MAX_QUOTE_LENGTH
            ? mb_substr($text, 0, self::MAX_QUOTE_LENGTH - 3, 'UTF-8').'...'
            : $text;
    }

    /**
     * @param  list<string>  $paragraphs
     */
    private function body(array $paragraphs, string $automatedNote = self::AUTOMATED_AFTER_REVIEW, bool $withContact = true): string
    {
        if ($withContact) {
            $paragraphs[] = 'If you think this was a mistake, please contact a moderator on the Deathgarden: Rebirth Discord.';
        }
        $paragraphs[] = $automatedNote;
        $paragraphs[] = self::SIGNATURE;

        return implode("\n\n", $paragraphs);
    }
}
