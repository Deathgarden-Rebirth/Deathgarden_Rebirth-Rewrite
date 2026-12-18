<?php

namespace App\Models\Admin;

use App\Enums\Game\ExperienceEventType;
use App\Models\AbstractFileBasedModel;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * End time of the experience and currency multipliers of the match configuration.
 *
 * When the end time is reached the multipliers are reset to 1 and the end time is cleared (expireIfDue, run every
 * minute by match-bonuses:expire and before every read). The values that were active are kept as the "expired"
 * snapshot: a match that started before the end time still gets them when it ends.
 */
class MatchBonusSchedule extends AbstractFileBasedModel
{
    const FILE_NAME = 'matchBonusSchedule';

    const CACHE_DURATION = 86400; // 1 Day

    const LOCK_NAME = 'matchBonusScheduleExpire';

    const CURRENCIES = ['currencyA', 'currencyB', 'currencyC'];

    /**
     * Unix timestamp when the multipliers are reset to 1; null means they stay until changed.
     */
    public ?int $endsAt = null;

    /**
     * Name of the running event, only shown in the admin area and the log.
     */
    public ?string $eventName = null;

    /**
     * Name of the event that ended last.
     */
    public ?string $expiredEventName = null;

    /**
     * End time of the bonus that was reset last, and its multipliers, for matches that started before it.
     */
    public ?int $expiredEndsAt = null;

    /** @var array<string, float> currencyA|currencyB|currencyC => multiplier */
    public array $expiredCurrency = [];

    /** @var array<string, float> ExperienceEventType value => multiplier */
    public array $expiredExperience = [];

    /**
     * Resets the multipliers to 1 when the end time has passed. Returns true when it reset them.
     */
    public static function expireIfDue(): bool
    {
        if (!static::get()->isDue())
            return false;

        return (bool)Cache::lock(static::LOCK_NAME, 10)->get(function () {
            $schedule = static::get();
            if (!$schedule->isDue())
                return false;

            $currency = CurrencyMultipliers::get();
            $experience = ExperienceMultipliers::get();

            $schedule->expiredEndsAt = $schedule->endsAt;
            $schedule->expiredEventName = $schedule->eventName;
            $schedule->eventName = null;
            $schedule->expiredCurrency = [];
            foreach (static::CURRENCIES as $field)
                $schedule->expiredCurrency[$field] = (float)$currency->$field;
            $schedule->expiredExperience = [];
            foreach (ExperienceEventType::cases() as $type)
                $schedule->expiredExperience[$type->value] = $experience->getEventTypeMultiplier($type);

            foreach (static::CURRENCIES as $field)
                $currency->$field = 1;
            foreach (ExperienceEventType::cases() as $type)
                $experience->setEventTypeMultiplier($type, 1);

            $schedule->endsAt = null;

            // Snapshot first: if a later save fails, matches that started before the end still get the bonus
            $schedule->save();
            $currency->save();
            $experience->save();

            Log::info('Match bonus ended, multipliers reset to 1', [
                'event' => $schedule->expiredEventName,
                'endedAt' => $schedule->expiredEndsAt,
                'currency' => $schedule->expiredCurrency,
                'experience' => $schedule->expiredExperience,
            ]);

            return true;
        });
    }

    public function isDue(): bool
    {
        return $this->endsAt !== null && now()->getTimestamp() >= $this->endsAt;
    }

    /**
     * Currency multiplier (currencyA|currencyB|currencyC) for a match started at $matchStart (now when null).
     */
    public static function currencyMultiplier(string $field, ?CarbonInterface $matchStart = null): float
    {
        static::expireIfDue();
        $schedule = static::get();

        if ($schedule->startedBeforeExpiredBonus($matchStart))
            return (float)($schedule->expiredCurrency[$field] ?? 1.0);
        if ($schedule->isDue())     // reset could not run (lock busy): the bonus is over anyway
            return 1.0;

        return (float)CurrencyMultipliers::get()->$field;
    }

    /**
     * Experience multiplier for a match started at $matchStart (now when null).
     */
    public static function experienceMultiplier(ExperienceEventType $type, ?CarbonInterface $matchStart = null): float
    {
        static::expireIfDue();
        $schedule = static::get();

        if ($schedule->startedBeforeExpiredBonus($matchStart))
            return (float)($schedule->expiredExperience[$type->value] ?? 1.0);
        if ($schedule->isDue())
            return 1.0;

        return ExperienceMultipliers::get()->getEventTypeMultiplier($type);
    }

    private function startedBeforeExpiredBonus(?CarbonInterface $matchStart): bool
    {
        return $matchStart !== null
            && $this->expiredEndsAt !== null
            && $matchStart->getTimestamp() < $this->expiredEndsAt;
    }

    protected static function getDefault(): ?static
    {
        return new static();
    }
}
