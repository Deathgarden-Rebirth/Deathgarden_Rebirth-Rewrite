<?php

namespace App\Models\Admin;

use App\Models\AbstractFileBasedModel;
use Carbon\CarbonInterface;

/**
 * When the experience and currency multipliers of the match configuration stop applying.
 * A match gets the bonus when it was started before the end time, so a match that is still running
 * at the end time keeps its bonus.
 */
class MatchBonusSchedule extends AbstractFileBasedModel
{
    const FILE_NAME = 'matchBonusSchedule';

    const CACHE_DURATION = 86400; // 1 Day

    /**
     * Unix timestamp after which the multipliers no longer apply; null means they apply until changed.
     */
    public ?int $endsAt = null;

    public function appliesAt(?CarbonInterface $time = null): bool
    {
        return $this->endsAt === null || ($time ?? now())->getTimestamp() < $this->endsAt;
    }

    /**
     * The multiplier to use for a match started at $time (now when null): the configured one, or 1 once the bonus ended.
     */
    public static function effective(float $multiplier, ?CarbonInterface $time = null): float
    {
        return static::get()->appliesAt($time) ? $multiplier : 1.0;
    }

    protected static function getDefault(): ?static
    {
        return new static();
    }
}
