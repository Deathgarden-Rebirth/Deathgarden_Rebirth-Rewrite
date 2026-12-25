<?php

namespace App\Http\Responses\Api\Player\Events;

use App\Enums\Game\RewardType;

/**
 * The events of a player as plain text, for the Events screen of the game: its Blueprint code reads the answer of the
 * exe's HTTP bridge and has no JSON parser, but can split a text at line breaks and at "|".
 *
 * One record per line, fields separated by "|", texts always last in their record:
 *
 *   v|1|serverTime
 *   wallet|iron|bloodCells|inkCells
 *   event|id|key|xp or challenges|startsAt|endsAt|claimUntil|ended|xp|unlockedTiers|claimedTiers|tiers|accent|name
 *   desc|eventId|description
 *   page|eventId|page|character|setId|title
 *   tier|eventId|position|tierId|page|xp|c or i|rewardId|amount|character|unlocked|claimed
 *   ch|eventId|index|challengeId|faction|goal|progress|completed|blueprint
 *   claim|n|status|eventId|claimed tier ids, comma separated|message      (only in the answer to a claim)
 *
 * Times are unix seconds, yes/no fields are 1 or 0, pages count from 0, positions from 1. New fields are only ever added
 * at the end of a record (before its text), new kinds of records are skipped by older clients.
 */
class GameEventLines
{
    const VERSION = 1;

    /**
     * @param array[] $events entries of GameEventEntry::make
     * @param array{0: int, 1: int, 2: int} $wallet
     */
    public static function make(array $events, array $wallet, ?array $claim = null): string
    {
        $lines = [
            ['v', static::VERSION, now()->getTimestamp()],
            ['wallet', ...$wallet],
        ];

        if ($claim !== null)
            $lines[] = ['claim', $claim['n'], $claim['status'], $claim['eventId'], implode(',', $claim['tiers']), $claim['message']];

        foreach ($events as $event) {
            $tiers = array_sum(array_map(fn (array $page) => count($page['tiers']), $event['pages']));
            $lines[] = ['event', $event['id'], $event['key'], $event['type'], $event['startsAt'], $event['endsAt'], $event['claimUntil'], $event['ended'],
                $event['xp'], $event['unlockedTiers'], $event['claimedTiers'], $tiers, $event['accent'], $event['name']];
            if ($event['description'] !== '')
                $lines[] = ['desc', $event['id'], $event['description']];

            foreach ($event['pages'] as $index => $page) {
                $lines[] = ['page', $event['id'], $index, $page['character'], $page['setId'], $page['title']];
                foreach ($page['tiers'] as $tier) {
                    $lines[] = ['tier', $event['id'], $tier['position'], $tier['id'], $index, $tier['xp'],
                        $tier['reward']->type === RewardType::Inventory ? 'i' : 'c', $tier['reward']->id, $tier['reward']->amount,
                        $tier['character'], $tier['unlocked'], $tier['claimed']];
                }
            }

            foreach ($event['challenges'] as $index => $challenge) {
                $lines[] = ['ch', $event['id'], $index, $challenge['challengeId'], $challenge['faction'], $challenge['goal'], $challenge['progress'],
                    $challenge['completed'], $challenge['blueprint']];
            }
        }

        return implode("\n", array_map(fn (array $fields) => implode('|', array_map(static::field(...), $fields)), $lines))."\n";
    }

    private static function field(mixed $value): string
    {
        if (is_bool($value))
            return $value ? '1' : '0';

        // Nothing in a field may look like a separator
        return trim(str_replace(['|', "\r\n", "\n", "\r"], ['/', ' ', ' ', ' '], (string) $value));
    }
}
