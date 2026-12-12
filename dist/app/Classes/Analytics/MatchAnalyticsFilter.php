<?php

namespace App\Classes\Analytics;

use App\Enums\Game\Faction;
use App\Enums\Game\Hunter;
use App\Enums\Game\Runner;
use Illuminate\Support\Carbon;

/**
 * The filters of the Match Analytics page: a period and optionally a character, a map and a game mode.
 *
 * Match charts count the matches the filters select. Player charts of the character's own faction (perks, powers,
 * weapons, vambrace, blood) count only that character's rows; the other faction's player charts count the players
 * in the matches with that character.
 */
class MatchAnalyticsFilter
{
    public const PERIODS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        '7' => 'Last 7 days',
        '30' => 'Last 30 days',
        '90' => 'Last 90 days',
        'all' => 'All time',
        'custom' => 'Custom range',
    ];

    public const DEFAULT_PERIOD = '30';

    private function __construct(
        public readonly string $period,
        /** first moment included, null: no lower bound */
        public readonly ?Carbon $from,
        /** first moment no longer included, null: up to now */
        public readonly ?Carbon $until,
        /** internal character value (Stalker, Smoke, Runner ...) */
        public readonly ?string $character,
        /** biome definition (Biome_Definition_WA_OG) */
        public readonly ?string $map,
        /** match configuration name */
        public readonly ?string $mode,
    ) {}

    /**
     * Reads the filters from the query string. Unknown or malformed values fall back to "no filter".
     */
    public static function fromInput(array $input, ?Carbon $now = null): static
    {
        $now ??= Carbon::now();
        $period = is_string($input['period'] ?? null) && array_key_exists($input['period'], static::PERIODS)
            ? $input['period'] : static::DEFAULT_PERIOD;

        [$from, $until] = match ($period) {
            'today' => [$now->copy()->startOfDay(), null],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->startOfDay()],
            'all' => [null, null],
            'custom' => [static::date($input['from'] ?? null), static::date($input['to'] ?? null)?->addDay()],
            default => [$now->copy()->subDays((int) $period), null],
        };
        if ($from !== null && $until !== null && $until->lessThanOrEqualTo($from)) {
            $until = null;
        }

        $character = $input['character'] ?? null;
        $character = is_string($character) && static::factionOf($character) !== null ? $character : null;

        $map = $input['map'] ?? null;
        $map = is_string($map) && preg_match('/^[A-Za-z0-9_]{1,128}$/', $map) ? $map : null;

        $mode = $input['mode'] ?? null;
        $mode = is_string($mode) && $mode !== '' && mb_strlen($mode) <= 120 ? $mode : null;

        return new static($period, $from, $until, $character, $map, $mode);
    }

    private static function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function factionOf(string $character): ?Faction
    {
        return match (true) {
            Hunter::tryFrom($character) !== null => Faction::Hunter,
            Runner::tryFrom($character) !== null => Faction::Runner,
            default => null,
        };
    }

    public function characterFaction(): ?Faction
    {
        return $this->character !== null ? static::factionOf($this->character) : null;
    }

    public function hasMatchFilter(): bool
    {
        return $this->character !== null || $this->map !== null || $this->mode !== null;
    }

    public function cacheKey(): string
    {
        return md5(json_encode([
            $this->period, $this->from?->toDateTimeString(), $this->until?->toDateTimeString(),
            $this->character, $this->map, $this->mode,
        ]));
    }

    /**
     * Restricts a query to the period on the given date column.
     *
     * @template T of \Illuminate\Database\Query\Builder
     *
     * @param  T  $query
     * @return T
     */
    public function period($query, string $dateColumn)
    {
        return $query
            ->when($this->from, fn ($q) => $q->where($dateColumn, '>=', $this->from))
            ->when($this->until, fn ($q) => $q->where($dateColumn, '<', $this->until));
    }

    /**
     * Restricts a query to the period and the matches the filters select.
     *
     * $rowFaction and $characterColumn are for player rows: when the filtered character belongs to that faction the
     * rows are restricted to that character, otherwise to the matches it played in.
     *
     * @template T of \Illuminate\Database\Query\Builder
     *
     * @param  T  $query
     * @return T
     */
    public function apply($query, string $dateColumn, string $matchColumn, ?Faction $rowFaction = null, ?string $characterColumn = null)
    {
        $this->period($query, $dateColumn);

        if ($this->map !== null) {
            $query->whereIn($matchColumn, fn ($q) => $q->select('id')->from('analytics_matches')->where('biome', $this->map));
        }
        if ($this->mode !== null) {
            $query->whereIn($matchColumn, fn ($q) => $q->select('id')->from('archived_games')->where('match_configuration', $this->mode));
        }
        if ($this->character !== null) {
            if ($characterColumn !== null && $rowFaction === $this->characterFaction()) {
                $query->where($characterColumn, $this->character);
            } else {
                $query->whereIn($matchColumn, fn ($q) => $q->select('archived_game_id')->from('archived_player_progressions')
                    ->where('played_character', $this->character));
            }
        }

        return $query;
    }

    /** "Last 30 days · Inquisitor · WA OG" */
    public function describe(): string
    {
        $period = $this->period === 'custom'
            ? ($this->from?->toDateString() ?? 'start').' – '.($this->until?->copy()->subDay()->toDateString() ?? 'today')
            : static::PERIODS[$this->period];

        return implode(' · ', array_filter([
            $period,
            $this->character !== null ? MatchAnalyticsQueries::characterName($this->character) : null,
            $this->map !== null ? MatchAnalyticsQueries::biomeName($this->map) : null,
            $this->mode,
        ]));
    }
}
