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
 * Experimental: the host very likely applies these percents to the experience and currencies it reports, while the
 * backend multiplies them too. Test only, see the analysis in the chat before using it for real.
 */
class GameModifierBuilder
{
    /** backend currency field => EGMCurrency name */
    const CURRENCIES = ['currencyA' => 'CurrencyA', 'currencyB' => 'CurrencyB', 'currencyC' => 'CurrencyC'];

    /** Fallback length when the bonus has no end time: the game asks again when a modifier ends. */
    const OPEN_END_SECONDS = 86400;

    /**
     * @return array<int, array> the active modifiers (empty when no multiplier differs from 1)
     */
    public static function activeModifiers(): array
    {
        MatchBonusSchedule::expireIfDue();
        $schedule = MatchBonusSchedule::get();

        $currencies = [];
        foreach (static::CURRENCIES as $field => $currencyId) {
            $percent = static::percent(MatchBonusSchedule::currencyMultiplier($field));
            if ($percent !== 0) {
                $currencies[] = ['CurrencyId' => $currencyId, 'CurrencyPercent' => $percent];
            }
        }

        $perEventType = [];
        foreach (ExperienceEventType::cases() as $type) {
            $percent = static::percent(MatchBonusSchedule::experienceMultiplier($type));
            if ($percent !== 0) {
                $perEventType[$type->value] = $percent;
            }
        }

        if (empty($currencies) && empty($perEventType)) {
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
                // The tally screen has one XP badge: the highest category bonus
                'ExperiencePercent' => empty($perEventType) ? 0 : max($perEventType),
                'CurrencyListPercent' => $currencies,
                'ProgressionExperiencePerEventType' => (object) $perEventType,
            ],
        ]];
    }

    /** Multiplier to the game's bonus percent: x2 -> 100, x1.5 -> 50, x1 -> 0. */
    public static function percent(float $multiplier): int
    {
        return (int) round(($multiplier - 1.0) * 100);
    }
}
