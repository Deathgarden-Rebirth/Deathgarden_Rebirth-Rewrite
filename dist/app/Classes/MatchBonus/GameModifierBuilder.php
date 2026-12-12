<?php

namespace App\Classes\MatchBonus;

use App\Enums\Game\ExperienceEventType;
use App\Models\Admin\MatchBonusSchedule;

/**
 * Turns the active match bonuses (Match Configuration multipliers) into the game's own "game modifiers"
 * (FGMGameModifier, read by UGMGameModifierComponent from modifierCenter/modifiers/me and /modifiers/{userId}).
 *
 * Found in the exe: the client reads response.root.modifiers[] and converts every entry with FJsonObjectConverter
 * into FGMGameModifier { StartDate, EndDate, Duration, RepeatDelay (unix seconds), Effects }. Effects is
 * FGMGameModifierEffects { ExperiencePercent, CurrencyListPercent[{ CurrencyId, CurrencyPercent }], OnlyForFaction,
 * ProgressionExperiencePerEventType, ... }. Active modifiers are summed; the tally screen shows ExperiencePercent and
 * the per currency percents as "X% BONUS" badges.
 *
 * The game applies the modifiers itself (checked on dev, 2026-12-12): the host sends experienceEvents and
 * earnedCurrencies already multiplied in playerEndOfMatch. ExperiencePercent applies to every experience category and
 * a category's ProgressionExperiencePerEventType percent is added on top of it (+50 and +50 gave x2). While
 * GAME_APPLIES_BONUSES is true the backend therefore takes those amounts as reported and does not multiply again.
 */
class GameModifierBuilder
{
    /**
     * true: the match bonuses are sent to the game as modifiers and the game applies them, the backend does not multiply.
     * false: no modifiers are sent and the backend multiplies in playerEndOfMatch.
     */
    const GAME_APPLIES_BONUSES = true;

    /** backend currency field => EGMCurrency name */
    const CURRENCIES = ['currencyA' => 'CurrencyA', 'currencyB' => 'CurrencyB', 'currencyC' => 'CurrencyC'];

    /** Fallback length when the bonus has no end time: the game asks again when a modifier ends. */
    const OPEN_END_SECONDS = 86400;

    /**
     * @return array<int, array> the active modifiers (empty when no multiplier differs from 1)
     */
    public static function activeModifiers(): array
    {
        if (! static::GAME_APPLIES_BONUSES) {
            return [];
        }

        MatchBonusSchedule::expireIfDue();
        $schedule = MatchBonusSchedule::get();

        $currencies = [];
        foreach (static::CURRENCIES as $field => $currencyId) {
            $percent = static::percent(MatchBonusSchedule::currencyMultiplier($field));
            if ($percent !== 0) {
                $currencies[] = ['CurrencyId' => $currencyId, 'CurrencyPercent' => $percent];
            }
        }

        // Percent of every experience category of the Match Configuration, as the backend would multiply it
        $categoryPercents = [];
        foreach (static::experienceCategories() as $type) {
            $categoryPercents[$type->value] = static::percent(MatchBonusSchedule::experienceMultiplier($type));
        }

        // The game adds ExperiencePercent to every category, so it only carries the bonus all categories share;
        // each category gets the rest. Category multiplier = 1 + (ExperiencePercent + its own percent) / 100.
        $shared = max(0, min($categoryPercents));
        $perEventType = [];
        foreach ($categoryPercents as $type => $percent) {
            if ($percent - $shared !== 0) {
                $perEventType[$type] = $percent - $shared;
            }
        }

        if (empty($currencies) && $shared === 0 && empty($perEventType)) {
            return [];
        }

        $now = now()->getTimestamp();
        $start = $now - 60;
        $end = ($schedule->endsAt !== null && $schedule->endsAt > $now) ? $schedule->endsAt : $now + static::OPEN_END_SECONDS;

        return [[
            'Name' => 'MatchBonus',
            'StartDate' => $start,
            'EndDate' => $end,
            'Duration' => $end - $start,
            'RepeatDelay' => 0,
            'Effects' => [
                'ExperiencePercent' => $shared,
                'CurrencyListPercent' => $currencies,
                'ProgressionExperiencePerEventType' => (object) $perEventType,
            ],
        ]];
    }

    /**
     * The experience categories the Match Configuration sets (CompletedChallenges has no multiplier there and is
     * left out, else the game would get -100% for it).
     *
     * @return ExperienceEventType[]
     */
    public static function experienceCategories(): array
    {
        return array_values(array_filter(
            ExperienceEventType::cases(),
            fn (ExperienceEventType $type) => $type !== ExperienceEventType::CompletedChallenges,
        ));
    }

    /** Multiplier to the game's bonus percent: x2 -> 100, x1.5 -> 50, x1 -> 0. */
    public static function percent(float $multiplier): int
    {
        return (int) round(($multiplier - 1.0) * 100);
    }
}
