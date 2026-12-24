<?php

namespace App\Models\Game\Events;

use App\Enums\Game\GameEventStatus;
use App\Enums\Game\GameEventType;
use App\Enums\Game\SeasonalEvent;
use App\Enums\Launcher\Patchline;
use App\Models\Game\TimedChallenge;
use App\Models\User\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

/**
 * An event with a reward track. Pages hold the tiers, every tier has one reward.
 *
 * @property int $id
 * @property string $key
 * @property GameEventType $type
 * @property GameEventStatus $status
 * @property array<string, string> $name
 * @property array<string, string> $description
 * @property array{accent?: string} $theme
 * @property string[] $characters
 * @property string|null $decoration
 * @property array<string, array{currency: string, amount: int}> $compensation
 * @property CarbonInterface|null $starts_at
 * @property CarbonInterface|null $ends_at
 * @property int $claim_days
 * @property CarbonInterface|null $settled_at
 */
class GameEvent extends Model
{
    // The languages the game is translated to
    const LANGUAGES = [
        'en' => 'English',
        'de' => 'German',
        'fr' => 'French',
        'es' => 'Spanish',
        'it' => 'Italian',
        'pl' => 'Polish',
        'pt-BR' => 'Portuguese (Brazil)',
        'nl' => 'Dutch',
        'ru' => 'Russian',
        'ar' => 'Arabic',
        'ja' => 'Japanese',
        'ko' => 'Korean',
        'zh-Hans' => 'Chinese (Simplified)',
    ];

    // Currency for an item the player already owns: about half of what the item costs in Iron
    const DEFAULT_COMPENSATION = [
        'Basic' => ['currency' => 'CurrencyA', 'amount' => 400],
        'Specialized' => ['currency' => 'CurrencyA', 'amount' => 800],
        'Rare' => ['currency' => 'CurrencyA', 'amount' => 1200],
        'Superior' => ['currency' => 'CurrencyA', 'amount' => 1600],
        'Epic' => ['currency' => 'CurrencyA', 'amount' => 2000],
        'Ultra' => ['currency' => 'CurrencyA', 'amount' => 3000],
    ];

    // For the qualities that hardly any item has (Legendary, Legacy, ...)
    const FALLBACK_COMPENSATION = ['currency' => 'CurrencyA', 'amount' => 800];

    const DECORATION_CACHE_KEY = 'gameEventDecoration';

    protected $guarded = ['id'];

    protected $attributes = [
        'status' => 'draft',
        'name' => '{}',
        'description' => '{}',
        'theme' => '{}',
        'characters' => '[]',
        'compensation' => '{}',
        'claim_days' => 7,
    ];

    protected $casts = [
        'type' => GameEventType::class,
        'status' => GameEventStatus::class,
        'name' => 'array',
        'description' => 'array',
        'theme' => 'array',
        'characters' => 'array',
        'compensation' => 'array',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'claim_days' => 'integer',
        'settled_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        $forget = fn () => Cache::forget(static::DECORATION_CACHE_KEY);
        static::saved($forget);
        static::deleted($forget);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(GameEventPage::class)->orderBy('position');
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(GameEventTier::class)->orderBy('position');
    }

    public function challenges(): HasMany
    {
        return $this->hasMany(GameEventChallenge::class)->orderBy('position');
    }

    public function timedChallenges(): HasMany
    {
        return $this->hasMany(TimedChallenge::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(GameEventProgress::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(GameEventClaim::class);
    }

    /**
     * The text in the wanted language, in English when it is not translated.
     *
     * @param array<string, string|null>|null $texts
     */
    public static function localized(?array $texts, string $language): ?string
    {
        return ($texts[$language] ?? null) ?: (($texts['en'] ?? null) ?: null);
    }

    public function displayName(): string
    {
        return static::localized($this->name, 'en') ?? 'Unnamed event';
    }

    /**
     * Until when unlocked rewards can be claimed. After that they are sent to the inbox.
     */
    public function claimUntil(): ?CarbonInterface
    {
        return $this->ends_at?->copy()->addDays($this->claim_days);
    }

    public function hasStarted(): bool
    {
        return $this->starts_at !== null && $this->starts_at->lessThanOrEqualTo(now());
    }

    public function hasEnded(): bool
    {
        return $this->ends_at !== null && $this->ends_at->lessThanOrEqualTo(now());
    }

    public function canClaim(): bool
    {
        return $this->claimUntil() !== null && $this->claimUntil()->isAfter(now()) && $this->settled_at === null;
    }

    /**
     * Players are in it or were in it: rewards somebody has can no longer change.
     */
    public function isPublic(): bool
    {
        return $this->status === GameEventStatus::Released && $this->hasStarted();
    }

    /**
     * draft, playtest, scheduled, live, claiming (over, rewards can still be claimed) or ended
     */
    public function phase(): string
    {
        return match (true) {
            $this->status === GameEventStatus::Draft => 'draft',
            $this->status === GameEventStatus::Playtest => $this->hasEnded() ? 'ended' : 'playtest',
            ! $this->hasStarted() => 'scheduled',
            ! $this->hasEnded() => 'live',
            $this->canClaim() => 'claiming',
            default => 'ended',
        };
    }

    /**
     * The game shows the event to this user: it runs, or it is over and rewards can still be claimed.
     */
    public function isVisibleTo(User $user): bool
    {
        if (! $this->canClaim())
            return false;

        return match ($this->status) {
            GameEventStatus::Released => $this->hasStarted(),
            GameEventStatus::Playtest => $user->canUsePatchline(Patchline::PLAYTESTER),
            default => false,
        };
    }

    /**
     * A match that started at this time counts for the event. Like the XP bonuses, the start of the match decides:
     * a match that was still running when the event ended counts, however late its result comes in.
     */
    public function countsFor(User $user, CarbonInterface $matchStart): bool
    {
        if ($this->ends_at === null || $matchStart->greaterThanOrEqualTo($this->ends_at) || $this->settled_at !== null)
            return false;

        return match ($this->status) {
            GameEventStatus::Released => $this->starts_at !== null && $matchStart->greaterThanOrEqualTo($this->starts_at),
            GameEventStatus::Playtest => $user->canUsePatchline(Patchline::PLAYTESTER),
            default => false,
        };
    }

    /**
     * The events the game shows to this user.
     *
     * @return Collection<int, static>
     */
    public static function visibleTo(User $user): Collection
    {
        return static::whereIn('status', [GameEventStatus::Released, GameEventStatus::Playtest])
            ->whereNull('settled_at')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (GameEvent $event) => $event->isVisibleTo($user))
            ->values();
    }

    /**
     * Decoration of the event that runs for everybody now. Read through SeasonalEventSettings::current(),
     * where the switch on the Match Configuration page goes first.
     */
    public static function currentDecoration(): ?SeasonalEvent
    {
        // Asked for by every match search and every open menu, a minute late is fine
        try {
            $value = Cache::remember(static::DECORATION_CACHE_KEY, 60, fn () => static::where('status', GameEventStatus::Released)
                ->whereNotNull('decoration')
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>', now())
                ->orderByDesc('starts_at')
                ->value('decoration') ?? '');
        } catch (QueryException $e) {
            // Matches have to start without a decoration too, for example while an update is being installed
            report($e);

            return null;
        }

        return SeasonalEvent::tryFrom($value);
    }
}
