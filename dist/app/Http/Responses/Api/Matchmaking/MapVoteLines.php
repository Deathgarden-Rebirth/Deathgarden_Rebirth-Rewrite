<?php

namespace App\Http\Responses\Api\Matchmaking;

/**
 * The map vote as text lines for the vote screen of the game, which reads answers through the exe's HTTP bridge and
 * has no JSON parser. One record per line, fields separated by "|", times in milliseconds relative to now (the game's
 * clock and the server's do not have to agree).
 *
 *   v|1|serverTime
 *   vote|none
 *   vote|open|matchId|leftMs|durationMs|players|voted|ready|myVote|myReady|mySide|hunterWeight
 *   vote|closed|matchId|sinceMs|releaseInMs|players|voted|ready|myVote|myReady|mySide|hunterWeight
 *   map|option|key|biome|votes|tag|bonusAmount|bonusCurrency|name          option 0 to 2: the cards
 *   map|3|random||votes||0||                                              the random map
 *   pip|option|side|me                                                    one per vote, in the order the players joined
 *   result|option|random|key|biome|tag|bonusAmount|bonusCurrency|name     the drawn map (closed only)
 *   other|key|biome|name                                                  maps to flip through when the random map won
 *
 * myVote is -1 without a vote, side is A (Hunter) or B (Scavenger), tag is new, reworked, bonus or empty.
 */
class MapVoteLines
{
    public const VERSION = 1;

    public static function make(?array $state): string
    {
        $lines = [self::line('v', self::VERSION, now()->getTimestamp())];

        if ($state === null) {
            $lines[] = self::line('vote', 'none');

            return implode("\n", $lines)."\n";
        }

        $lines[] = self::line(
            'vote', $state['open'] ? 'open' : 'closed', $state['matchId'],
            $state['open'] ? $state['leftMs'] : $state['sinceMs'],
            $state['open'] ? $state['durationMs'] : $state['releaseInMs'],
            $state['players'], $state['voted'], $state['ready'], $state['myVote'], (int) $state['myReady'], $state['mySide'],
            rtrim(rtrim(number_format($state['hunterWeight'], 2, '.', ''), '0'), '.'),
        );

        foreach ($state['cards'] as $option => $card) {
            $lines[] = self::line('map', $option, $card['key'], $card['biome'], $card['votes'], $card['tag'], $card['bonusAmount'], $card['bonusCurrency'], $card['name']);
        }
        $lines[] = self::line('map', 3, 'random', '', $state['randomVotes'], '', 0, '', '');

        foreach ($state['pips'] as $pip) {
            $lines[] = self::line('pip', $pip['option'], $pip['side'], (int) $pip['me']);
        }

        if ($state['result'] !== null) {
            $result = $state['result'];
            $lines[] = self::line('result', $result['option'], (int) $result['random'], $result['key'], $result['biome'], $result['tag'], $result['bonusAmount'], $result['bonusCurrency'], $result['name']);

            foreach ($state['others'] as $other) {
                $lines[] = self::line('other', $other['key'], $other['biome'], $other['name']);
            }
        }

        return implode("\n", $lines)."\n";
    }

    private static function line(mixed ...$fields): string
    {
        return implode('|', array_map(self::field(...), $fields));
    }

    /**
     * A field must not hold the separator or a line break.
     */
    private static function field(mixed $value): string
    {
        return trim(str_replace(['|', "\r\n", "\n", "\r"], ['/', ' ', ' ', ' '], (string) $value));
    }
}
