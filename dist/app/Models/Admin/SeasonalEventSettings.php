<?php

namespace App\Models\Admin;

use App\Enums\Game\SeasonalEvent;
use App\Models\AbstractFileBasedModel;
use App\Models\Game\Events\GameEvent;

/**
 * The seasonal event switch: which event the game shows, and from when until when.
 *
 * Separate from the XP and currency bonuses (MatchBonusSchedule), both can run on their own. Whether the event runs is
 * worked out on every read, so nothing has to be scheduled for its start or end.
 */
class SeasonalEventSettings extends AbstractFileBasedModel
{
    const FILE_NAME = 'seasonalEventSettings';

    const CACHE_DURATION = 86400; // 1 Day

    /**
     * SeasonalEvent value, null when the switch is off.
     */
    public ?string $event = null;

    /**
     * Unix timestamp; null means it is already running.
     */
    public ?int $startsAt = null;

    /**
     * Unix timestamp; null means it runs until it is switched off.
     */
    public ?int $endsAt = null;

    /**
     * How many of 100 new matches are played on the event's own map, if there is one for the lobby size.
     */
    public int $mapShare = 50;

    /**
     * The event that runs right now, null when there is none. The switch goes first; without it the decoration of the
     * running event of the Events page is used.
     */
    public static function current(): ?SeasonalEvent
    {
        $settings = static::get();

        return $settings->isRunning() ? $settings->selected() : GameEvent::currentDecoration();
    }

    /**
     * The event that is switched on, also when it has not started yet or is already over.
     */
    public function selected(): ?SeasonalEvent
    {
        return $this->event === null ? null : SeasonalEvent::tryFrom($this->event);
    }

    public function isRunning(): bool
    {
        return $this->selected() !== null && ! $this->isPlanned() && ! $this->isOver();
    }

    public function isPlanned(): bool
    {
        return $this->startsAt !== null && now()->getTimestamp() < $this->startsAt;
    }

    public function isOver(): bool
    {
        return $this->endsAt !== null && now()->getTimestamp() >= $this->endsAt;
    }

    protected static function getDefault(): ?static
    {
        return new static();
    }
}
