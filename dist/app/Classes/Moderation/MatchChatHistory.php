<?php

namespace App\Classes\Moderation;

use App\Models\Admin\Archive\ArchivedGame;
use App\Models\Game\Moderation\MatchChatMessage;
use App\Models\User\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The full chat of matches for the admin area: the stored chat messages, or the chat archived with
 * the match for matches from before match_chat_messages existed.
 */
class MatchChatHistory
{
    /**
     * @param  iterable<string>  $matchIds
     * @param  Collection<string, ArchivedGame>|null  $archivedGames  Keyed by match ID, loaded when null.
     * @return array<string, list<array{time: Carbon, userId: ?string, user: ?User, message: string, blocked: ?bool}>>
     *     Keyed by match ID; blocked is null when unknown (archived chat).
     */
    public static function forMatches(iterable $matchIds, ?Collection $archivedGames = null): array
    {
        $matchIds = collect($matchIds)->filter()->unique()->values();
        if ($matchIds->isEmpty()) {
            return [];
        }

        $stored = MatchChatMessage::whereIn('match_id', $matchIds)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy('match_id');

        $missing = $matchIds->reject(fn (string $id) => $stored->has($id));
        $archivedGames ??= ArchivedGame::whereIn('id', $missing)->get()->keyBy('id');

        $lines = [];
        foreach ($matchIds as $id) {
            if ($stored->has($id)) {
                $lines[$id] = $stored->get($id)->map(fn (MatchChatMessage $message) => [
                    'time' => $message->created_at,
                    'userId' => $message->user_id,
                    'message' => $message->message,
                    'blocked' => $message->blocked,
                    'blockReason' => $message->block_reason,
                ])->all();
            } elseif ($archivedGames->has($id) && ! empty($archivedGames->get($id)->chat_messages)) {
                $lines[$id] = array_map(fn ($message) => [
                    'time' => $message->messageTime,
                    'userId' => $message->userId,
                    'message' => $message->message,
                    'blocked' => null,
                ], $archivedGames->get($id)->getChatMessages());
            }
        }

        $users = User::whereIn('id', collect($lines)->flatten(1)->pluck('userId')->filter()->unique()->values())
            ->get()
            ->keyBy('id');

        foreach ($lines as $id => $matchLines) {
            foreach ($matchLines as $i => $line) {
                $lines[$id][$i]['user'] = $line['userId'] === null ? null : $users->get($line['userId']);
            }
        }

        return $lines;
    }

    /**
     * @return list<array{time: Carbon, userId: ?string, user: ?User, message: string, blocked: ?bool}>
     */
    public static function forMatch(string $matchId, ?ArchivedGame $archivedGame = null): array
    {
        $archived = $archivedGame === null ? null : collect([$matchId => $archivedGame]);

        return static::forMatches([$matchId], $archived)[$matchId] ?? [];
    }
}
