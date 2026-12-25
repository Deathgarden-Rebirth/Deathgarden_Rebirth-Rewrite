<?php

namespace App\Http\Responses\Api\Player\Events;

use App\Classes\Config\EventAssets;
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
 * After the events, and not in the answer to a claim, comes what the screen needs to draw rewards and challenges that
 * are not built into it:
 *
 *   cht|eventId|index|string table|key|English text with {0} for the goal
 *   item|itemId|piece|rarity|asset path|string table|key|English name      (every item of a tier, every outfit of a page)
 *   dep|itemId|asset path                                                   (to load before the item is put on a character)
 *   art|eventId|characters, comma separated     who stands on the picture of the event: in front first, then behind
 *   sig|signature
 *
 * piece: v vambrace, l lower body, u upper body, h head, w weapon, empty for anything else. The signature changes when
 * anything but the progress of the player changes; the screen builds its pages once per signature.
 *
 * Times are unix seconds, yes/no fields are 1 or 0, pages count from 0, positions from 1. New fields are only ever added
 * at the end of a record (before its text), new kinds of records are skipped by older clients.
 */
class GameEventLines
{
    const VERSION = 1;

    const PIECES = ['Vambrace' => 'v', 'Lower body' => 'l', 'Upper body' => 'u', 'Head' => 'h', 'Weapon' => 'w'];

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

        $texts = [];
        $items = [];
        $shape = [];

        foreach ($events as $event) {
            $tiers = array_sum(array_map(fn (array $page) => count($page['tiers']), $event['pages']));
            $lines[] = ['event', $event['id'], $event['key'], $event['type'], $event['startsAt'], $event['endsAt'], $event['claimUntil'], $event['ended'],
                $event['xp'], $event['unlockedTiers'], $event['claimedTiers'], $tiers, $event['accent'], $event['name']];
            if ($event['description'] !== '')
                $lines[] = ['desc', $event['id'], $event['description']];
            $picture = static::picture($event);
            if ($picture !== [])
                $lines[] = ['art', $event['id'], implode(',', $picture)];

            foreach ($event['pages'] as $index => $page) {
                $lines[] = ['page', $event['id'], $index, $page['character'], $page['setId'], $page['title']];
                $shape[] = ['page', $event['id'], $index, $page['character'], $page['setId'], $page['title']];
                if ($page['setId'] !== null)
                    $items[$page['setId']] ??= ['', '', ''];

                foreach ($page['tiers'] as $tier) {
                    $shape[] = [$tier['id'], $tier['position'], $tier['xp'], $tier['reward']->type->value, $tier['reward']->id, $tier['reward']->amount, $tier['character']];
                    if ($tier['reward']->type === RewardType::Inventory)
                        $items[$tier['reward']->id] = [static::PIECES[$tier['slot']] ?? '', $tier['quality'] ?? '', $tier['name'] ?? ''];

                    $lines[] = ['tier', $event['id'], $tier['position'], $tier['id'], $index, $tier['xp'],
                        $tier['reward']->type === RewardType::Inventory ? 'i' : 'c', $tier['reward']->id, $tier['reward']->amount,
                        $tier['character'], $tier['unlocked'], $tier['claimed']];
                }
            }

            foreach ($event['challenges'] as $index => $challenge) {
                $lines[] = ['ch', $event['id'], $index, $challenge['challengeId'], $challenge['faction'], $challenge['goal'], $challenge['progress'],
                    $challenge['completed'], $challenge['blueprint']];
                $text = EventAssets::challenge($challenge['blueprint']);
                $texts[] = ['cht', $event['id'], $index, $text['table'] ?? '', $text['key'] ?? '', $challenge['text']];
                $shape[] = ['ch', $event['id'], $index, $challenge['blueprint'], $challenge['goal'], $challenge['faction']];
            }

            $shape[] = ['event', $event['id'], $event['type'], $event['name'], $event['endsAt'], $event['accent'], $picture];
        }

        // The answer to a claim only brings progress, the screen already has the rest
        if ($claim === null) {
            $deps = [];
            foreach ($items as $id => [$piece, $quality, $name]) {
                $asset = EventAssets::item($id);
                $texts[] = ['item', $id, $piece, $quality, $asset['path'] ?? '', $asset['table'] ?? '', $asset['key'] ?? '', ($asset['name'] ?? '') ?: $name];
                foreach ($asset['deps'] ?? [] as $dep)
                    $deps[] = ['dep', $id, $dep];
            }

            $lines = [...$lines, ...$texts, ...$deps];
            $lines[] = ['sig', substr(md5(json_encode([$shape, $texts, $deps])), 0, 12)];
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

    /**
     * The characters chosen for the picture of the event that have a page in it, in the order of their pages, at most
     * three (one for a challenge event, which the screen shows as a single page). Empty: the screen takes the first pages.
     *
     * @return string[]
     */
    public static function picture(array $event): array
    {
        $chosen = $event['characters'] ?? [];
        if ($chosen === [])
            return [];

        $picture = [];
        foreach ($event['pages'] as $page) {
            // A page without a character of its own shows whoever its first item is for
            $character = $page['character'] ?? collect($page['tiers'])->pluck('character')->filter()->first();
            if ($character !== null && in_array($character, $chosen, true) && ! in_array($character, $picture, true))
                $picture[] = $character;
        }

        return array_slice($picture, 0, $event['type'] === 'xp' ? 3 : 1);
    }
}
