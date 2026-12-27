<?php

namespace App\Http\Responses\Api\Player\Events;

use App\Enums\Game\GameEventType;
use App\Enums\Game\RewardType;
use App\Http\Responses\Api\General\Reward;
use App\Http\Responses\Api\Player\Challenges\GetChallengesEntry;
use App\Classes\Config\EventChallengeConfig;
use App\Models\Game\CatalogItem;
use App\Models\Game\Events\GameEvent;
use App\Models\Game\Events\GameEventPage;
use App\Models\User\PlayerData;
use App\Services\Events\GameEventService;
use Illuminate\Support\Collection;
use Ramsey\Uuid\Uuid;

/**
 * One event with the progress of a player, as the Events screen of the game gets it.
 *
 * Provisional: no released client reads this yet. This is the only place that knows the format, so it can still be
 * fitted to what the client can parse.
 */
class GameEventEntry
{
    public static function make(GameEvent $event, PlayerData $playerData, GameEventService $service, string $language): array
    {
        $claims = $event->claims()->where('player_data_id', $playerData->id)->pluck('id', 'game_event_tier_id');
        $unlocked = $service->unlockedTierCount($event, $playerData);
        $isPass = $event->type === GameEventType::Xp;

        // Who wears each item, for the figure of the page
        $characters = GameEventPage::charactersOf($event->tiers->where('reward_type', RewardType::Inventory)->pluck('reward_id'));

        // Piece and rarity of every item on the track and of the outfits the pages stand for
        $catalog = CatalogItem::findMany($event->tiers->where('reward_type', RewardType::Inventory)->pluck('reward_id')
            ->merge($event->pages->pluck('set_item_id')->filter())->unique(), ['id', 'display_name', 'meta_quality'])->keyBy('id');

        $total = 0;
        $totals = [];
        foreach ($event->tiers as $tier)
            $totals[$tier->id] = $total += $tier->required_xp;

        return [
            'id' => $event->id,
            'key' => $event->key,
            'type' => $event->type->value,
            'name' => GameEvent::localized($event->name, $language) ?? '',
            'description' => GameEvent::localized($event->description, $language) ?? '',
            'accent' => $event->theme['accent'] ?? null,
            'characters' => $event->characters,
            'startsAt' => $event->starts_at?->getTimestamp(),
            'endsAt' => $event->ends_at?->getTimestamp(),
            'claimUntil' => $event->claimUntil()?->getTimestamp(),
            'ended' => $event->hasEnded(),
            'xp' => $isPass ? $service->experienceOf($event, $playerData) : 0,
            'unlockedTiers' => $unlocked,
            'claimedTiers' => $claims->count(),
            'pages' => $event->pages->map(fn (GameEventPage $page) => [
                // Empty without an own title: the game has the name of the outfit (setId) in the player's language
                'title' => GameEvent::localized($page->title, $language) ?? '',
                // Who stands on the page while no reward is picked
                'character' => $page->character ?? static::emblemCharacter($event, $page, $characters, $catalog),
                'setId' => $page->set_item_id === null ? null : static::hex($page->set_item_id),
                'tiers' => $page->tiers->map(fn ($tier) => [
                    'id' => $tier->id,
                    'position' => $tier->position,
                    // Experience over the whole track at which the tier unlocks
                    'xp' => $isPass ? $totals[$tier->id] : 0,
                    'reward' => static::reward($tier->reward_type, $tier->reward_id, $tier->amount),
                    // Null for currencies and for items that belong to no single character (weapon skins)
                    'character' => $characters[$tier->reward_id] ?? null,
                    // Items only: which piece it is (Head, Upper body, Lower body, Vambrace, Weapon, Emblem; null: none of them)
                    'slot' => $tier->reward_type === RewardType::Inventory ? static::slot($catalog->get($tier->reward_id)) : null,
                    'quality' => $tier->reward_type === RewardType::Inventory ? $catalog->get($tier->reward_id)?->meta_quality?->value : null,
                    // The name from the catalog, for an item the game files have no translated name of
                    'name' => $tier->reward_type === RewardType::Inventory && $catalog->has($tier->reward_id)
                        ? GameEventPage::readableItemName($catalog->get($tier->reward_id)->display_name) : null,
                    'unlocked' => $tier->position <= $unlocked,
                    'claimed' => $claims->has($tier->id),
                ])->all(),
            ])->all(),
            'challenges' => $isPass ? [] : static::challenges($event, $playerData, $service),
        ];
    }

    /**
     * Item ids go out like in the inventory: 32 hex digits.
     */
    public static function reward(RewardType $type, string $id, int $amount): Reward
    {
        return new Reward($type, $amount, $type === RewardType::Inventory ? static::hex($id) : $id);
    }

    private static function challenges(GameEvent $event, PlayerData $playerData, GameEventService $service): array
    {
        $progress = $service->challengeProgress($event, $playerData);

        return $event->challenges->map(fn ($challenge) => [
            // The id getChallenges uses, so the screen can use the game's own text of the challenge
            'challengeId' => GetChallengesEntry::ID_PREFIX.$challenge->timed_challenge_id,
            'blueprint' => $challenge->blueprint_path,
            'faction' => $challenge->faction->value,
            'goal' => $challenge->completion_value,
            // The game's own English text with {0} for the goal; the game has it in the player's language
            'text' => EventChallengeConfig::CHALLENGES[$challenge->blueprint_path][1] ?? '',
            'progress' => $progress[$challenge->id]['progress'],
            'completed' => $progress[$challenge->id]['completed'],
        ])->all();
    }

    /** Emblems are for everybody, so somebody has to wear them on a page without a character. */
    private static function emblemCharacter(GameEvent $event, GameEventPage $page, array $characters, Collection $catalog): ?string
    {
        // The game shows a challenge event as one page
        $tiers = $event->type === GameEventType::Xp ? $page->tiers : $event->tiers;
        $ids = $tiers->where('reward_type', RewardType::Inventory)->pluck('reward_id');

        return GameEventPage::emblemCharacter($catalog->only($ids->all())->pluck('display_name'), array_intersect_key($characters, $ids->flip()->all()));
    }

    private static function slot(?CatalogItem $item): ?string
    {
        return $item === null ? null : GameEventPage::slotOf($item->display_name);
    }

    private static function hex(string $uuid): string
    {
        return Uuid::fromString($uuid)->getHex()->toString();
    }
}
