<?php

namespace App\Services\Events;

use App\Classes\Character\HunterItemConfig\HunterEmblems;
use App\Classes\Config\EventAssets;
use App\Classes\Config\EventChallengeConfig;
use App\Classes\Factory\TimedChallengeFactory;
use App\Enums\Game\GameEventStatus;
use App\Enums\Game\GameEventType;
use App\Enums\Game\RewardType;
use App\Models\Game\CatalogItem;
use App\Models\Game\Events\GameEvent;
use App\Models\Game\Events\GameEventPage;
use App\Models\Game\Events\GameEventTier;
use Illuminate\Support\Collection;

/**
 * Checks an event before players see it. Errors stop a playtest or release, warnings are only shown.
 */
class GameEventValidator
{
    // What the Events screen of the game has room for
    const MAX_PAGES = 13;
    const MAX_TIERS_PER_PASS_PAGE = 7;
    const MAX_TIERS_PER_CHALLENGE_PAGE = 10;
    const MAX_CHALLENGES = 10;
    const MAX_EMBLEM_PICTURES = 5;

    const CURRENCIES = ['CurrencyA' => 'Iron', 'CurrencyB' => 'Blood Cells', 'CurrencyC' => 'Ink Cells'];

    /**
     * @return array{errors: string[], warnings: string[]}
     */
    public function check(GameEvent $event): array
    {
        $event->load('pages.tiers', 'tiers', 'challenges');

        $errors = [];
        $warnings = [];

        if (($event->name['en'] ?? '') === '')
            $errors[] = 'The event has no English name.';

        $this->checkDates($event, $errors, $warnings);
        $this->checkTrack($event, $errors, $warnings);
        $this->checkRewards($event, $errors, $warnings);
        if ($event->type === GameEventType::Challenges)
            $this->checkChallenges($event, $errors, $warnings);
        else
            $this->checkEffort($event, $warnings);
        $this->checkTexts($event, $warnings);

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    private function checkDates(GameEvent $event, array &$errors, array &$warnings): void
    {
        if ($event->starts_at === null || $event->ends_at === null) {
            $errors[] = 'Start and end are not both set.';

            return;
        }

        if ($event->ends_at->lessThanOrEqualTo($event->starts_at))
            $errors[] = 'The end is not after the start.';
        elseif ($event->hasEnded() && ! $event->isPublic())
            $errors[] = 'The end is in the past.';
        elseif ($event->status !== GameEventStatus::Released && $event->hasStarted())
            $warnings[] = 'The start is in the past: the event is live for everybody the moment it is released.';
    }

    private function checkTrack(GameEvent $event, array &$errors, array &$warnings): void
    {
        if ($event->tiers->isEmpty())
            $errors[] = 'The track has no rewards.';
        if ($event->pages->count() > static::MAX_PAGES)
            $errors[] = 'The Events screen shows at most '.static::MAX_PAGES.' pages.';

        $perPage = $event->type === GameEventType::Xp ? static::MAX_TIERS_PER_PASS_PAGE : static::MAX_TIERS_PER_CHALLENGE_PAGE;
        foreach ($event->pages as $page) {
            if ($page->tiers->isEmpty())
                $errors[] = "Page {$page->position} has no rewards.";
            elseif ($page->tiers->count() > $perPage)
                $errors[] = "Page {$page->position} has {$page->tiers->count()} rewards, the screen shows at most $perPage.";
            if ($page->set_item_id === null && ($page->title['en'] ?? '') === '')
                $errors[] = "Page {$page->position} has neither an outfit nor a title.";
        }

        if ($event->type === GameEventType::Xp) {
            foreach ($event->tiers->where('required_xp', '<=', 0) as $tier)
                $errors[] = "Reward {$tier->position} needs no XP.";
        }
    }

    private function checkRewards(GameEvent $event, array &$errors, array &$warnings): void
    {
        /** @var Collection<int, GameEventTier> $items */
        $items = $event->tiers->where('reward_type', RewardType::Inventory);
        $catalog = CatalogItem::findMany($items->pluck('reward_id')->unique())->keyBy('id');
        $defaults = GameEventService::defaultItemIds();

        foreach ($event->tiers->where('reward_type', RewardType::Currency) as $tier) {
            if (! isset(static::CURRENCIES[$tier->reward_id]) || $tier->amount < 1)
                $errors[] = "Reward {$tier->position} is no valid currency amount.";
        }

        foreach ($items as $tier) {
            $item = $catalog->get($tier->reward_id);
            if ($item === null)
                $errors[] = "Reward {$tier->position} is not in the catalog.";
            elseif (in_array($item->id, $defaults, true))
                $warnings[] = 'Every player already owns "'.GameEventPage::readableItemName($item->display_name)."\" (reward {$tier->position}).";
            elseif (HunterEmblems::isReserved(str_replace('-', '', $item->id)))
                $warnings[] = '"'.GameEventPage::readableItemName($item->display_name)."\" (reward {$tier->position}) is no reward: it is a retired emblem, No Emblem or the emblem of the staff.";
        }

        foreach ($items->groupBy('reward_id')->filter(fn ($tiers) => $tiers->count() > 1) as $tiers)
            $warnings[] = 'Rewards '.$tiers->pluck('position')->join(', ', ' and ').' are the same item. Players get currency for the second one.';

        $earlier = GameEventTier::where('game_event_id', '!=', $event->id)
            ->where('reward_type', RewardType::Inventory)
            ->whereIn('reward_id', $items->pluck('reward_id'))
            ->whereRelation('event', 'status', GameEventStatus::Released->value)
            ->with('event:id,name')
            ->get();
        if ($earlier->isNotEmpty())
            $warnings[] = $earlier->unique('reward_id')->count().' item(s) were already a reward of '
                .$earlier->map(fn (GameEventTier $tier) => $tier->event->displayName())->unique()->join(', ', ' and ').'.';

        $sets = CatalogItem::with('bundleItems:id')->findMany($event->pages->pluck('set_item_id')->filter())->keyBy('id');
        foreach ($event->pages->whereNotNull('set_item_id') as $page) {
            $set = $sets->get($page->set_item_id);
            if ($set === null) {
                $errors[] = "The outfit of page {$page->position} is not in the catalog.";
                continue;
            }
            $missing = $set->bundleItems->pluck('id')->diff($page->tiers->pluck('reward_id'))->count();
            if ($missing > 0)
                $warnings[] = "Page {$page->position}: $missing piece(s) of the outfit are not among its rewards.";
        }

        $this->checkPictures($event, $items, $catalog, $warnings);
    }

    /**
     * What the Events screen of the game can draw: on a page it pictures one vambrace, lower body, upper body and head
     * of the page's character, puts the first weapon skin into its hands and shows up to five emblems as charms. Every
     * other item is a card with its name and rarity.
     */
    private function checkPictures(GameEvent $event, Collection $items, Collection $catalog, array &$warnings): void
    {
        $characters = GameEventPage::charactersOf($items->pluck('reward_id'));

        // The game shows a challenge event as one page
        $pages = $event->type === GameEventType::Xp ? $event->pages->map(fn (GameEventPage $page) => [$page]) : collect([$event->pages->all()]);
        if ($event->type !== GameEventType::Xp && $event->pages->count() > 1)
            $warnings[] = 'The Events screen shows a challenge event as one page, with the character and the title of its first page.';

        foreach ($pages as $group) {
            $first = $group[0] ?? null;
            if ($first === null)
                continue;

            $character = $first->character;
            $taken = [];
            $byName = [];
            $notHeld = [];
            $emblems = 0;
            foreach ($group as $page) {
                foreach ($page->tiers->where('reward_type', RewardType::Inventory) as $tier) {
                    $item = $catalog->get($tier->reward_id);
                    if ($item === null)
                        continue;

                    $name = GameEventPage::readableItemName($item->display_name);
                    $itemCharacter = $characters[$item->id] ?? null;
                    $character ??= $itemCharacter;
                    $slot = GameEventPage::slotOf($item->display_name);
                    $fits = $itemCharacter === null || $itemCharacter === $character;
                    // The figure is posed for the signature weapon of its Hunter and holds no other. The card has its picture anyway
                    if ($slot === 'Weapon' && $fits && ! isset($taken[$slot]) && GameEventPage::weaponOf($item->display_name) !== (GameEventPage::SIGNATURE_WEAPONS[$character] ?? null))
                        $notHeld[] = $tier->position;

                    if (EventAssets::item(str_replace('-', '', $item->id)) === null)
                        $warnings[] = "The game files have nothing for \"$name\" (reward {$tier->position}): the Events screen shows it without a name and a picture.";
                    elseif ($slot === GameEventPage::EMBLEM && $emblems < static::MAX_EMBLEM_PICTURES)
                        $emblems++;
                    elseif ($slot === null || $slot === GameEventPage::EMBLEM || ! $fits || isset($taken[$slot]))
                        $byName[] = $tier->position;
                    else
                        $taken[$slot] = true;
                }
            }

            if ($byName !== [])
                $warnings[] = 'Reward'.(count($byName) > 1 ? 's ' : ' ').collect($byName)->join(', ', ' and ').' '.(count($byName) > 1 ? 'are' : 'is')
                    .' shown by name only: a page pictures one piece per part of the body and one weapon, of the character of its first item, and '.static::MAX_EMBLEM_PICTURES.' emblems.';
            if ($notHeld !== [])
                $warnings[] = 'The weapon of reward '.collect($notHeld)->join(', ', ' and ').' has its picture on the card, but the character does not hold it: the figures are posed for one weapon each.';
        }

        // Who stands on the picture of the event in the list
        $chosen = count($event->characters ?? []);
        if ($event->type !== GameEventType::Xp && $chosen > 1)
            $warnings[] = "The picture of a challenge event shows the first of the $chosen chosen characters.";
    }

    private function checkChallenges(GameEvent $event, array &$errors, array &$warnings): void
    {
        $challenges = $event->challenges;
        if ($challenges->count() !== $event->tiers->count())
            $errors[] = "Every completed challenge unlocks one reward: {$challenges->count()} challenge(s) do not match {$event->tiers->count()} reward(s).";
        if ($challenges->count() > static::MAX_CHALLENGES)
            $errors[] = 'The Events screen shows at most '.static::MAX_CHALLENGES.' challenges.';

        foreach ($challenges as $challenge) {
            if (! TimedChallengeFactory::isValidBlueprintPath($challenge->blueprint_path) || ! EventChallengeConfig::exists($challenge->blueprint_path))
                $errors[] = "Challenge {$challenge->position} does not exist in the game.";
            elseif (EventChallengeConfig::CHALLENGES[$challenge->blueprint_path][2] === null)
                $warnings[] = "Challenge {$challenge->position} was never used as a timed challenge before. Complete it once in the playtest.";
            if ($challenge->completion_value < 1)
                $errors[] = "Challenge {$challenge->position} has no goal.";
        }

        if ($challenges->pluck('blueprint_path')->duplicates()->isNotEmpty())
            $warnings[] = 'A challenge is in the list more than once. Progress counts for all of its entries at the same time.';
    }

    /**
     * A pass that asks for more matches a day than players really play is not finished by many.
     */
    private function checkEffort(GameEvent $event, array &$warnings): void
    {
        $estimate = MatchExperienceEstimate::get();
        if ($estimate['average'] <= 0 || $estimate['perPlayerDay'] <= 0 || $event->starts_at === null || $event->ends_at === null || $event->hasEnded())
            return;

        // What is left of the event counts once it runs
        $days = $event->starts_at->max(now())->diffInDays($event->ends_at);
        $matches = (int) ceil($event->tiers->sum('required_xp') / $estimate['average']);
        if ($days <= 0 || $matches / $days <= $estimate['perPlayerDay'])
            return;

        $warnings[] = 'The whole track takes about '.number_format($matches).' matches, '.round($matches / $days, 1).' on every day '
            .($event->hasStarted() ? 'that is left' : 'of the event').'. Players play '.$estimate['perPlayerDay'].' on a day they play.';
    }

    private function checkTexts(GameEvent $event, array &$warnings): void
    {
        $texts = ['name' => $event->name];
        if (($event->description['en'] ?? '') !== '')
            $texts['description'] = $event->description;
        foreach ($event->pages as $page) {
            if (($page->title['en'] ?? '') !== '')
                $texts["title of page {$page->position}"] = $page->title;
        }

        foreach ($texts as $label => $translations) {
            $missing = array_diff_key(GameEvent::LANGUAGES, array_filter($translations));
            unset($missing['en']);
            if ($missing !== [])
                $warnings[] = "The $label is not translated to ".collect($missing)->values()->join(', ', ' and ').'. The English text is shown there.';
        }
    }
}
