<?php

namespace App\Services\Events;

use App\Enums\Game\ChallengeType;
use App\Enums\Game\GameEventStatus;
use App\Enums\Game\GameEventType;
use App\Enums\Game\RewardType;
use App\Exceptions\GameEventException;
use App\Models\Game\Events\GameEvent;
use App\Models\Game\Events\GameEventChallenge;
use App\Models\Game\Events\GameEventPage;
use App\Models\Game\Events\GameEventTier;
use App\Models\Game\TimedChallenge;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What admins do with events: create, copy, edit, and move them through draft, playtest and release.
 */
class GameEventEditor
{
    public function __construct(private readonly GameEventValidator $validator)
    {
    }

    public function create(string $name, GameEventType $type): GameEvent
    {
        return GameEvent::create([
            'key' => $this->freeKey($name),
            'type' => $type,
            'status' => GameEventStatus::Draft,
            'name' => ['en' => $name],
            'compensation' => GameEvent::DEFAULT_COMPENSATION,
        ]);
    }

    /**
     * A new draft with everything of the event except its dates.
     */
    public function duplicate(GameEvent $event): GameEvent
    {
        return DB::transaction(function () use ($event) {
            $copy = $event->replicate(['settled_at', 'starts_at', 'ends_at']);
            $copy->status = GameEventStatus::Draft;
            $copy->name = [...$event->name, 'en' => $event->displayName().' (copy)'];
            $copy->key = $this->freeKey($event->displayName());
            $copy->save();

            foreach ($event->pages()->with('tiers')->get() as $page) {
                $newPage = $copy->pages()->create($page->only(['position', 'set_item_id', 'character', 'title']));
                foreach ($page->tiers as $tier) {
                    $newPage->tiers()->create([
                        ...$tier->only(['position', 'reward_type', 'reward_id', 'amount', 'required_xp']),
                        'game_event_id' => $copy->id,
                    ]);
                }
            }

            foreach ($event->challenges as $challenge)
                $copy->challenges()->create($challenge->only(['position', 'blueprint_path', 'faction', 'completion_value']));

            return $copy;
        });
    }

    /**
     * Saves the whole editor page. Rows keep their id, so claims stay with their tier when a draft is reordered.
     *
     * @param array $data validated by SaveGameEventRequest
     *
     * @throws GameEventException when players already took part and the change would touch what they have
     */
    public function save(GameEvent $event, array $data): GameEvent
    {
        return DB::transaction(function () use ($event, $data) {
            /** @var GameEvent $event */
            $event = GameEvent::lockForUpdate()->with('pages', 'tiers', 'challenges')->findOrFail($event->id);

            if ($event->updated_at?->getTimestamp() !== (int) $data['version'])
                throw new GameEventException('Somebody else saved this event in the meantime. Reload the page to get their version.', 409);
            if ($event->settled_at !== null)
                throw new GameEventException($event->status === GameEventStatus::Playtest
                    ? 'This playtest is over. Put the event back to draft to change it.'
                    : 'This event is over and its rewards were sent out. Copy it to run it again.', 409);

            if ($event->isPublic())
                $this->checkLiveChanges($event, $data);

            $time = fn (?string $value) => $value === null || $value === '' ? null : Carbon::parse($value, config('app.timezone'));

            $event->fill([
                'type' => $data['type'],
                'name' => $this->texts($data['name'] ?? []),
                'description' => $this->texts($data['description'] ?? []),
                'theme' => $data['theme'] ?? [],
                'characters' => array_values($data['characters'] ?? []),
                'decoration' => $data['decoration'] ?? null,
                'compensation' => $data['compensation'] ?? [],
                'starts_at' => $time($data['starts_at'] ?? null),
                'ends_at' => $time($data['ends_at'] ?? null),
                'claim_days' => $data['claim_days'],
            ]);
            // Also when only a tier changed: the version of the next save depends on it
            $event->updated_at = now()->max($event->updated_at?->copy()->addSecond() ?? now());
            $event->save();

            $this->savePages($event, $data['pages'] ?? []);
            $this->saveChallenges($event, $event->type === GameEventType::Challenges ? ($data['challenges'] ?? []) : []);

            $event = $event->fresh();
            if ($event->status !== GameEventStatus::Draft) {
                $this->assertReady($event);
                $this->syncTimedChallenges($event);
            }

            return $event->fresh();
        });
    }

    /**
     * Shows the event to playtesters and admins, right away.
     */
    public function startPlaytest(GameEvent $event): GameEvent
    {
        return DB::transaction(function () use ($event) {
            if ($event->isPublic())
                throw new GameEventException('The event already runs for everybody.', 409);

            $this->assertReady($event);
            $event->status = GameEventStatus::Playtest;
            $event->save();
            $this->syncTimedChallenges($event);

            return $event;
        });
    }

    /**
     * Schedules the event for everybody. What playtesters did is removed, so everybody starts at zero.
     */
    public function release(GameEvent $event): GameEvent
    {
        return DB::transaction(function () use ($event) {
            if ($event->status === GameEventStatus::Released)
                throw new GameEventException('The event is already released.', 409);

            $this->assertReady($event);
            $this->removeProgress($event);
            $event->status = GameEventStatus::Released;
            // A playtest that ran to its end is closed as well
            $event->settled_at = null;
            $event->save();
            $this->syncTimedChallenges($event);

            return $event;
        });
    }

    /**
     * Back to a draft, as long as it has not started for everybody.
     */
    public function withdraw(GameEvent $event): GameEvent
    {
        return DB::transaction(function () use ($event) {
            if ($event->isPublic())
                throw new GameEventException('The event has started, players have progress in it. End it instead.', 409);

            $this->removeProgress($event);
            $event->status = GameEventStatus::Draft;
            $event->settled_at = null;
            $event->save();

            return $event;
        });
    }

    /**
     * Ends a running event now. Rewards can still be claimed for the claim period.
     */
    public function end(GameEvent $event): GameEvent
    {
        return DB::transaction(function () use ($event) {
            if (! in_array($event->phase(), ['live', 'playtest'], true))
                throw new GameEventException('The event is not running.', 409);

            $event->ends_at = now();
            if ($event->starts_at === null || $event->starts_at->isAfter($event->ends_at))
                $event->starts_at = $event->ends_at;
            $event->save();
            $this->syncTimedChallenges($event);

            return $event;
        });
    }

    public function delete(GameEvent $event): void
    {
        if ($event->status !== GameEventStatus::Draft)
            throw new GameEventException('Only drafts can be deleted.', 409);

        $event->delete();
    }

    /**
     * Keeps the timed challenges the game plays in line with the event: times, goals, and which there are.
     */
    public function syncTimedChallenges(GameEvent $event): void
    {
        $event->load('challenges');
        $keep = [];

        foreach ($event->challenges as $challenge) {
            $timed = $challenge->timed_challenge_id === null ? null : TimedChallenge::find($challenge->timed_challenge_id);

            // Progress belongs to the blueprint, another one starts at zero
            if ($timed !== null && $timed->blueprint_path !== $challenge->blueprint_path)
                $timed = null;

            if ($timed === null) {
                $timed = new TimedChallenge();
                $timed->start_time = now();
            }

            $timed->game_event_id = $event->id;
            $timed->type = ChallengeType::Event;
            $timed->faction = $challenge->faction;
            $timed->blueprint_path = $challenge->blueprint_path;
            $timed->completion_value = $challenge->completion_value;
            // A playtest runs right away, whatever the start date says
            if ($event->status === GameEventStatus::Released)
                $timed->start_time = $event->starts_at;
            elseif ($timed->start_time->isFuture())
                $timed->start_time = now();
            $timed->end_time = $event->ends_at;
            // The rewards are on the tiers and have to be claimed; what is in here would be granted on completion
            $timed->rewards = [];
            $timed->save();

            $keep[] = $timed->id;
            if ($challenge->timed_challenge_id !== $timed->id) {
                $challenge->timed_challenge_id = $timed->id;
                $challenge->save();
            }
        }

        $event->timedChallenges()->whereNotIn('id', $keep)->delete();
    }

    private function assertReady(GameEvent $event): void
    {
        $errors = $this->validator->check($event)['errors'];
        if ($errors !== [])
            throw new GameEventException(implode("\n", $errors), 422);
    }

    private function removeProgress(GameEvent $event): void
    {
        $event->claims()->delete();
        $event->progress()->delete();
        // Takes the challenge progress with it
        $event->timedChallenges()->delete();
        $event->challenges()->update(['timed_challenge_id' => null]);
    }

    /**
     * Once the event runs for everybody, nothing may become worse for a player: texts and the look are free, the end can
     * move, goals can only get lower, and a reward can change as long as nobody has claimed it.
     */
    private function checkLiveChanges(GameEvent $event, array $data): void
    {
        $refuse = fn (string $message) => throw new GameEventException($message, 422);
        $time = fn (?string $value) => $value ? Carbon::parse($value, config('app.timezone')) : null;

        if ($data['type'] !== $event->type->value)
            $refuse('The kind of track cannot change while the event runs.');
        if (! $time($data['starts_at'] ?? null)?->isSameMinute($event->starts_at))
            $refuse('The event has already started, the start time cannot change.');
        $end = $time($data['ends_at'] ?? null);
        if ($end === null || ($end->isBefore($event->ends_at) && ! $end->isSameMinute($event->ends_at)))
            $refuse('The end can only be moved to a later time while the event runs. Use "End now" to stop it.');
        if ((int) $data['claim_days'] < $event->claim_days)
            $refuse('The claim period cannot get shorter while the event runs.');

        $rows = [];
        foreach ($data['pages'] ?? [] as $page) {
            foreach ($page['tiers'] ?? [] as $tier)
                $rows[] = ['page' => $page['id'] ?? null, ...$tier];
        }

        $claimed = $event->claims()->distinct()->pluck('game_event_tier_id')->all();
        foreach ($event->tiers as $index => $tier) {
            $row = $rows[$index] ?? null;
            if ($row === null || (int) ($row['id'] ?? 0) !== $tier->id || (int) $row['page'] !== $tier->game_event_page_id)
                $refuse('Rewards cannot be removed or moved while the event runs. New ones can only be added at the end.');
            if ((int) $row['required_xp'] > $tier->required_xp)
                $refuse("Reward {$tier->position}: the XP can only get lower while the event runs.");

            $same = $row['reward_type'] === $tier->reward_type->value && $row['reward_id'] === $tier->reward_id && (int) $row['amount'] === $tier->amount;
            if (! $same && in_array($tier->id, $claimed, true))
                $refuse("Reward {$tier->position} was already claimed by players and cannot change.");
        }

        $challenges = array_values($data['challenges'] ?? []);
        foreach ($event->challenges as $index => $challenge) {
            $row = $challenges[$index] ?? null;
            if ($row === null || (int) ($row['id'] ?? 0) !== $challenge->id || $row['blueprint_path'] !== $challenge->blueprint_path || $row['faction'] !== $challenge->faction->value)
                $refuse('Challenges cannot be removed, moved or replaced while the event runs. New ones can only be added at the end.');
            if ((int) $row['completion_value'] > $challenge->completion_value)
                $refuse("Challenge {$challenge->position}: the goal can only get lower while the event runs.");
        }
    }

    private function savePages(GameEvent $event, array $pages): void
    {
        $pageIds = [];
        $tierIds = [];
        $tierPosition = 0;

        foreach (array_values($pages) as $index => $row) {
            $page = $event->pages->firstWhere('id', $row['id'] ?? null) ?? new GameEventPage(['game_event_id' => $event->id]);
            $page->fill([
                'position' => $index + 1,
                'set_item_id' => $row['set_item_id'] ?? null,
                'character' => $row['character'] ?? null,
                'title' => $this->texts($row['title'] ?? []),
            ])->save();
            $pageIds[] = $page->id;

            foreach (array_values($row['tiers'] ?? []) as $tierRow) {
                $isItem = $tierRow['reward_type'] === RewardType::Inventory->value;
                $tier = $event->tiers->firstWhere('id', $tierRow['id'] ?? null) ?? new GameEventTier(['game_event_id' => $event->id]);
                $tier->fill([
                    'game_event_page_id' => $page->id,
                    'position' => ++$tierPosition,
                    'reward_type' => $tierRow['reward_type'],
                    'reward_id' => $isItem ? strtolower($tierRow['reward_id']) : $tierRow['reward_id'],
                    'amount' => $isItem ? 1 : $tierRow['amount'],
                    'required_xp' => $event->type === GameEventType::Xp ? $tierRow['required_xp'] : 0,
                ])->save();
                $tierIds[] = $tier->id;
            }
        }

        $event->tiers()->whereNotIn('id', $tierIds)->delete();
        $event->pages()->whereNotIn('id', $pageIds)->delete();
    }

    private function saveChallenges(GameEvent $event, array $rows): void
    {
        $ids = [];
        foreach (array_values($rows) as $index => $row) {
            $challenge = $event->challenges->firstWhere('id', $row['id'] ?? null) ?? new GameEventChallenge(['game_event_id' => $event->id]);
            $challenge->fill([
                'position' => $index + 1,
                'blueprint_path' => $row['blueprint_path'],
                'faction' => $row['faction'],
                'completion_value' => $row['completion_value'],
            ])->save();
            $ids[] = $challenge->id;
        }

        $event->challenges()->whereNotIn('id', $ids)->delete();
    }

    /**
     * Only known languages, without empty texts.
     */
    private function texts(array $texts): array
    {
        return collect($texts)
            ->only(array_keys(GameEvent::LANGUAGES))
            ->map(fn ($text) => trim((string) $text))
            ->filter(fn (string $text) => $text !== '')
            ->all();
    }

    private function freeKey(string $name): string
    {
        $base = Str::limit(Str::slug($name), 50, '') ?: 'event';
        $key = $base;
        for ($i = 2; GameEvent::where('key', $key)->exists(); ++$i)
            $key = "$base-$i";

        return $key;
    }
}
