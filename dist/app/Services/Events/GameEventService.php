<?php

namespace App\Services\Events;

use App\Classes\Character\CharacterItemConfig;
use App\Enums\Game\GameEventStatus;
use App\Enums\Game\GameEventType;
use App\Enums\Game\Hunter;
use App\Enums\Game\ItemQuality;
use App\Enums\Game\RewardType;
use App\Enums\Game\Runner;
use App\Exceptions\GameEventException;
use App\Models\Game\CatalogItem;
use App\Models\Game\Events\GameEvent;
use App\Models\Game\Events\GameEventClaim;
use App\Models\Game\Events\GameEventProgress;
use App\Models\Game\Events\GameEventTier;
use App\Models\Game\Inbox\InboxMessage;
use App\Models\User\PlayerData;
use App\Models\User\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;

/**
 * What players do with events: earn experience, unlock tiers, claim rewards, and get the rest by inbox afterwards.
 */
class GameEventService
{
    const INBOX_TAG = 'Event';

    /**
     * The lock playerEndOfMatch holds while it changes the wallet of a player. A claim at the same moment would
     * otherwise be overwritten by the wallet the match end has read before.
     */
    public static function walletLockName(string $userId): string
    {
        return 'playerEndOfMatch'.$userId;
    }

    /**
     * Adds the experience of a match to every event pass that ran for the player when the match started. Called once
     * per player and match by playerEndOfMatch, with the XP bonuses already included.
     */
    public function addMatchExperience(User $user, PlayerData $playerData, int $experience, CarbonInterface $matchStart): void
    {
        if ($experience <= 0)
            return;

        $events = GameEvent::where('type', GameEventType::Xp)
            ->whereIn('status', [GameEventStatus::Released, GameEventStatus::Playtest])
            ->whereNull('settled_at')
            ->get()
            ->filter(fn (GameEvent $event) => $event->countsFor($user, $matchStart));

        foreach ($events as $event) {
            GameEventProgress::createOrFirst(['game_event_id' => $event->id, 'player_data_id' => $playerData->id])
                ->increment('xp', $experience);
        }
    }

    /**
     * Experience of the player on the track, 0 on challenge events.
     */
    public function experienceOf(GameEvent $event, PlayerData $playerData): int
    {
        return (int) $event->progress()->where('player_data_id', $playerData->id)->value('xp');
    }

    /**
     * Progress of the event's challenges: game event challenge id => [progress, completed].
     *
     * @return array<int, array{progress: int, completed: bool}>
     */
    public function challengeProgress(GameEvent $event, PlayerData $playerData): array
    {
        $pivots = DB::table('player_data_timed_challenge')
            ->where('player_data_id', $playerData->id)
            ->whereIn('timed_challenge_id', $event->challenges->pluck('timed_challenge_id')->filter())
            ->get()
            ->keyBy('timed_challenge_id');

        $result = [];
        foreach ($event->challenges as $challenge) {
            $pivot = $challenge->timed_challenge_id === null ? null : $pivots->get($challenge->timed_challenge_id);
            // "claimed" is set when the game reports the challenge as completed and stays, the progress can be
            // overwritten by a late report. The progress also counts, for goals that were lowered afterwards.
            $completed = $pivot !== null && ($pivot->claimed || $pivot->progress >= $challenge->completion_value);

            $result[$challenge->id] = [
                'progress' => $completed ? $challenge->completion_value : min((int) ($pivot->progress ?? 0), $challenge->completion_value),
                'completed' => $completed,
            ];
        }

        return $result;
    }

    /**
     * How many tiers the player has reached, claimed or not.
     */
    public function unlockedTierCount(GameEvent $event, PlayerData $playerData): int
    {
        if ($event->type === GameEventType::Challenges) {
            $completed = count(array_filter($this->challengeProgress($event, $playerData), fn (array $c) => $c['completed']));

            return min($completed, $event->tiers->count());
        }

        $experience = $this->experienceOf($event, $playerData);
        $count = 0;
        foreach ($event->tiers as $tier) {
            $experience -= $tier->required_xp;
            if ($experience < 0)
                break;
            ++$count;
        }

        return $count;
    }

    /**
     * Unlocked tiers without a claim, in track order.
     *
     * @return Collection<int, GameEventTier>
     */
    public function claimableTiers(GameEvent $event, PlayerData $playerData): Collection
    {
        $claimed = $event->claims()->where('player_data_id', $playerData->id)->pluck('game_event_tier_id')->all();

        return $event->tiers
            ->take($this->unlockedTierCount($event, $playerData))
            ->reject(fn (GameEventTier $tier) => in_array($tier->id, $claimed, true))
            ->values()
            ->toBase();
    }

    /**
     * Gives the player the reward of one tier, or of every unlocked tier when none is named.
     *
     * @return array{claims: GameEventClaim[], playerData: PlayerData}
     *
     * @throws GameEventException
     */
    public function claim(User $user, GameEvent $event, ?int $tierId = null): array
    {
        if (! $event->isVisibleTo($user))
            throw new GameEventException('The event is not open.', 410);

        return $this->withWallet($user, function (PlayerData $playerData) use ($event, $tierId) {
            $tiers = $this->claimableTiers($event, $playerData);

            if ($tierId !== null) {
                $tiers = $tiers->where('id', $tierId)->values();
                if ($tiers->isEmpty())
                    throw new GameEventException('This reward is locked or already claimed.', 409);
            }

            $claims = $tiers->map(function (GameEventTier $tier) use ($event, $playerData) {
                $reward = $this->resolveReward($event, $tier, $playerData);
                $claim = $this->saveClaim($event, $tier, $playerData, $reward, false);
                $this->grant($reward, $playerData);

                return $claim;
            })->all();

            $playerData->inventory()->syncWithoutDetaching($this->completedOutfits($event, $tiers, $playerData));
            $playerData->save();

            return ['claims' => $claims, 'playerData' => $playerData];
        });
    }

    /**
     * Claims the named tiers, of whatever events they belong to. For the Events screen of the game, which collects the
     * player's clicks and may send one twice: tiers that are locked, claimed or not open are left out without an error.
     *
     * @param int[] $tierIds
     * @return array{claims: GameEventClaim[], events: GameEvent[], playerData: PlayerData|null}
     */
    public function claimTiers(User $user, array $tierIds): array
    {
        $tiers = GameEventTier::whereIn('id', $tierIds)->get(['id', 'game_event_id']);
        $events = GameEvent::with('pages.tiers', 'tiers', 'challenges')->findMany($tiers->pluck('game_event_id')->unique())
            ->filter(fn (GameEvent $event) => $event->isVisibleTo($user))
            ->values();

        return $this->withWallet($user, function (PlayerData $playerData) use ($events, $tierIds) {
            $claims = [];
            foreach ($events as $event) {
                $wanted = $this->claimableTiers($event, $playerData)->whereIn('id', $tierIds)->values();
                foreach ($wanted as $tier) {
                    $reward = $this->resolveReward($event, $tier, $playerData);
                    $claims[] = $this->saveClaim($event, $tier, $playerData, $reward, false);
                    $this->grant($reward, $playerData);
                }
                $playerData->inventory()->syncWithoutDetaching($this->completedOutfits($event, $wanted, $playerData));
            }
            $playerData->save();

            return ['claims' => $claims, 'events' => $events->all(), 'playerData' => $playerData];
        });
    }

    /**
     * After the claim period: everything players unlocked and did not claim goes to their inbox, one message per player.
     * Can be repeated, what was sent once is recorded as claimed.
     *
     * @return int|null players who got a message, null when somebody has to be tried again
     */
    public function settle(GameEvent $event): ?int
    {
        if ($event->status === GameEventStatus::Draft || $event->settled_at !== null || $event->ends_at === null || $event->canClaim())
            return 0;

        $sent = 0;
        $complete = true;

        // A playtest leaves nothing behind
        if ($event->status === GameEventStatus::Released) {
            $event->load('pages', 'tiers', 'challenges');

            foreach ($this->participants($event)->chunk(500) as $ids) {
                $users = User::whereIn('id', PlayerData::whereIn('id', $ids)->select('user_id'))->get();

                foreach ($users as $user) {

                    try {
                        $sent += $this->mailRest($event, $user) ? 1 : 0;
                    } catch (\Throwable $e) {
                        $complete = false;
                        Log::error('Event rewards could not be sent to the inbox', ['event' => $event->key, 'user' => $user->id, 'error' => $e->getMessage()]);
                    }
                }
            }
        }

        if (! $complete)
            return null;

        $event->settled_at = now();
        $event->save();

        return $sent;
    }

    /**
     * How the event is going, for the admin page.
     *
     * @return array{players: int, finished: int, claimed: int, mailed: int}
     *     players: with any progress, finished: reached the last reward, claimed: rewards handed out (mailed: of those by inbox)
     */
    public function statistics(GameEvent $event): array
    {
        $event->loadMissing('tiers', 'challenges');

        if ($event->type === GameEventType::Xp) {
            $finished = $event->tiers->isEmpty() ? 0 : $event->progress()->where('xp', '>=', max(1, $event->tiers->sum('required_xp')))->count();
        } else {
            $completed = DB::table('player_data_timed_challenge as progress')
                ->join('timed_challenges as challenge', 'challenge.id', '=', 'progress.timed_challenge_id')
                ->where('challenge.game_event_id', $event->id)
                ->where(fn ($query) => $query->where('progress.claimed', true)->orWhereColumn('progress.progress', '>=', 'challenge.completion_value'))
                ->groupBy('progress.player_data_id')
                ->havingRaw('count(*) >= ?', [max(1, min($event->challenges->count(), $event->tiers->count()))])
                ->select('progress.player_data_id');
            $finished = DB::query()->fromSub($completed, 'finished')->count();
        }

        return [
            'players' => $this->participants($event)->count(),
            'finished' => $finished,
            'claimed' => $event->claims()->count(),
            'mailed' => $event->claims()->where('mailed', true)->count(),
        ];
    }

    /**
     * @return Collection<int, int> player data ids with progress in the event
     */
    private function participants(GameEvent $event): Collection
    {
        if ($event->type === GameEventType::Xp)
            return $event->progress()->where('xp', '>', 0)->orderBy('player_data_id')->pluck('player_data_id')->toBase();

        return DB::table('player_data_timed_challenge')
            ->whereIn('timed_challenge_id', $event->challenges->pluck('timed_challenge_id')->filter())
            ->where(fn ($query) => $query->where('progress', '>', 0)->orWhere('claimed', true))
            ->distinct()
            ->orderBy('player_data_id')
            ->pluck('player_data_id');
    }

    private function mailRest(GameEvent $event, User $user): bool
    {
        return $this->withWallet($user, function (PlayerData $playerData) use ($event, $user) {
            $tiers = $this->claimableTiers($event, $playerData);
            if ($tiers->isEmpty())
                return false;

            $currencies = [];
            $items = [];
            foreach ($tiers as $tier) {
                $reward = $this->resolveReward($event, $tier, $playerData, array_keys($items));
                $this->saveClaim($event, $tier, $playerData, $reward, true);

                if ($reward['type'] === RewardType::Currency)
                    $currencies[$reward['id']] = ($currencies[$reward['id']] ?? 0) + $reward['amount'];
                else
                    $items[$reward['id']] = 1;
            }

            foreach ($this->completedOutfits($event, $tiers, $playerData, array_keys($items)) as $setId)
                $items[$setId] = 1;

            $claimable = [];
            foreach ($currencies as $id => $amount)
                $claimable[] = ['type' => 'Currency', 'amount' => $amount, 'id' => $id];
            foreach (array_keys($items) as $id)
                $claimable[] = ['type' => 'Inventory', 'amount' => 1, 'id' => $id];

            // The game tells messages apart by the second they were received in
            $received = now()->startOfSecond();
            while (InboxMessage::withTrashed()->where('user_id', $user->id)->where('received', $received)->exists())
                $received = $received->copy()->addSecond();

            $message = new InboxMessage();
            $message->received = $received;
            $message->user_id = $user->id;
            $message->title = $event->displayName().' has ended';
            $message->body = 'You did not claim all of your rewards during the event. They are attached to this message.';
            $message->flag = 'NEW';
            $message->tag = static::INBOX_TAG;
            $message->claimable = $claimable;
            $message->save();

            return true;
        });
    }

    /**
     * Runs the callback in one transaction with the wallet of the player to itself.
     *
     * @throws GameEventException
     */
    private function withWallet(User $user, callable $callback): mixed
    {
        try {
            return Cache::lock(static::walletLockName($user->id), 30)->block(10, fn () => DB::transaction(function () use ($user, $callback) {
                $playerData = PlayerData::where('user_id', $user->id)->lockForUpdate()->firstOrFail();

                return $callback($playerData);
            }));
        } catch (LockTimeoutException) {
            throw new GameEventException('Another request for this player is still running.', 409);
        }
    }

    /**
     * The reward of a tier, or currency when the player already has the item.
     *
     * @param string[] $alsoOwned item ids the player is about to get
     * @return array{type: RewardType, id: string, amount: int, compensated: bool}
     */
    private function resolveReward(GameEvent $event, GameEventTier $tier, PlayerData $playerData, array $alsoOwned = []): array
    {
        $owned = $tier->reward_type === RewardType::Inventory
            && (in_array($tier->reward_id, $alsoOwned, true) || $this->ownsItem($playerData, $tier->reward_id));

        if ($owned) {
            $compensation = static::compensationFor($event, CatalogItem::find($tier->reward_id)?->meta_quality);

            return ['type' => RewardType::Currency, 'id' => $compensation['currency'], 'amount' => $compensation['amount'], 'compensated' => true];
        }

        return ['type' => $tier->reward_type, 'id' => $tier->reward_id, 'amount' => $tier->amount, 'compensated' => false];
    }

    /**
     * @return array{currency: string, amount: int}
     */
    public static function compensationFor(GameEvent $event, ?ItemQuality $quality): array
    {
        return $event->compensation[$quality?->value ?? ''] ?? GameEvent::DEFAULT_COMPENSATION[$quality?->value ?? ''] ?? GameEvent::FALLBACK_COMPENSATION;
    }

    private function saveClaim(GameEvent $event, GameEventTier $tier, PlayerData $playerData, array $reward, bool $mailed): GameEventClaim
    {
        return GameEventClaim::create([
            'game_event_id' => $event->id,
            'game_event_tier_id' => $tier->id,
            'player_data_id' => $playerData->id,
            'reward_type' => $reward['type'],
            'reward_id' => $reward['id'],
            'amount' => $reward['amount'],
            'compensated' => $reward['compensated'],
            'mailed' => $mailed,
        ]);
    }

    private function grant(array $reward, PlayerData $playerData): void
    {
        if ($reward['type'] === RewardType::Inventory) {
            $playerData->inventory()->syncWithoutDetaching([$reward['id']]);

            return;
        }

        match ($reward['id']) {
            'CurrencyA' => $playerData->currency_a += $reward['amount'],
            'CurrencyB' => $playerData->currency_b += $reward['amount'],
            'CurrencyC' => $playerData->currency_c += $reward['amount'],
        };
    }

    /**
     * Buying an outfit also gives the outfit itself (PurchaseController::purchaseSet), so the last piece of it does too.
     *
     * @param string[] $alsoOwned item ids the player is about to get
     * @return string[] outfits that are complete with these tiers and not owned yet
     */
    private function completedOutfits(GameEvent $event, Collection $tiers, PlayerData $playerData, array $alsoOwned = []): array
    {
        $sets = CatalogItem::with('bundleItems:id')
            ->findMany($event->pages->whereIn('id', $tiers->pluck('game_event_page_id'))->pluck('set_item_id')->filter()->unique());
        if ($sets->isEmpty())
            return [];

        $wanted = $sets->pluck('id')->merge($sets->flatMap->bundleItems->pluck('id'))->unique();
        $owned = $playerData->inventory()->whereIn('catalog_items.id', $wanted)->pluck('catalog_items.id')->merge($alsoOwned);

        return $sets
            ->filter(fn (CatalogItem $set) => $set->bundleItems->isNotEmpty()
                && ! $owned->contains($set->id)
                && $set->bundleItems->pluck('id')->diff($owned)->isEmpty())
            ->pluck('id')
            ->all();
    }

    public function ownsItem(PlayerData $playerData, string $itemId): bool
    {
        return in_array($itemId, static::defaultItemIds(), true)
            || $playerData->inventory()->where('catalog_items.id', $itemId)->exists();
    }

    /**
     * Customizations every player has from the start.
     *
     * @return string[] uuids
     */
    public static function defaultItemIds(): array
    {
        static $ids = null;

        return $ids ??= collect([...Runner::cases(), ...Hunter::cases()])
            ->flatMap(function (Runner|Hunter $character) {
                /** @var class-string<CharacterItemConfig> $config */
                $config = $character->getItemConfigClass();

                return $config::getDefaultCustomizations();
            })
            ->map(fn (string $id) => Uuid::fromString($id)->toString())
            ->unique()
            ->values()
            ->all();
    }
}
