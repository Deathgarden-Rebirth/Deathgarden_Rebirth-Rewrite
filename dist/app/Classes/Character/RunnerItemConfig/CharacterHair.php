<?php

namespace App\Classes\Character\RunnerItemConfig;

/**
 * The hair of a character with an Appearance tab in the Loadout: one hairstyle and one hair color are always equipped.
 * Every player owns all of them, see CharacterData::grantHair. Which set a character has is set in its item config
 * ($hair). A new set must be added to SETS too.
 */
abstract class CharacterHair
{
    /** @var array<class-string<CharacterHair>> */
    public const SETS = [
        DeadfallHair::class,
        SkandiHair::class,
    ];

    // Hex ids, upper case
    public const DEFAULT_STYLE = '';

    public const DEFAULT_COLOR = '';

    public const STYLES = [];

    // Shared by all characters (tags Runner.Runner and Runner.Skandi), only the default differs
    public const COLORS = [
        '04A4627BC56A5B0DB887B6D7A9948771', // RN_RUNNER_HairColor_Auburn_Item
        '1565708FD2E25946A3FCB91AC66C8EFD', // RN_RUNNER_HairColor_Black_Item
        '77A5EF6E13FB5E01BCD00C636846F361', // RN_RUNNER_HairColor_Blond_Item
        '9FB265EA280250E3999FA9A31D02A6F9', // RN_RUNNER_HairColor_Brown_Item
        '59CCD937C96259D1A9A5CD1398CC36F5', // RN_RUNNER_HairColor_Gray_Item
        '4EF74EC433AF559DAA375E9416D4224D', // RN_RUNNER_HairColor_Red_Item
        'DC5C5F8CF7D05447B61D47D367916989', // RN_RUNNER_HairColor_White_Item
    ];

    /**
     * @return string[] every hairstyle and hair color of this character (hex, upper case)
     */
    public static function all(): array
    {
        return [...static::STYLES, ...static::COLORS];
    }

    /**
     * @return string[] every hairstyle and hair color of all characters (hex, upper case)
     */
    public static function ofEveryone(): array
    {
        return array_values(array_unique(array_merge(...array_map(fn (string $set) => $set::all(), self::SETS))));
    }

    /**
     * Makes sure that the equipment contains exactly one hairstyle and one hair color of this character. For each of the
     * two the first match wins: the new equipment (if it holds several, one that is not equipped yet), what is equipped
     * now, the default. Hair of other characters is removed.
     *
     * @param string[] $equipment hex ids that should be equipped
     * @param string[] $current hex ids that are equipped now
     * @return string[] hex ids, the other items unchanged
     */
    public static function complete(array $equipment, array $current = []): array
    {
        $upper = fn (array $hexIds) => array_map('strtoupper', array_values($hexIds));
        $everyHair = self::ofEveryone();
        $result = array_values(array_filter($equipment, fn ($hexId) => !in_array(strtoupper($hexId), $everyHair, true)));

        foreach ([[static::STYLES, static::DEFAULT_STYLE], [static::COLORS, static::DEFAULT_COLOR]] as [$kind, $default]) {
            $new = array_values(array_intersect($upper($equipment), $kind));
            $old = array_values(array_intersect($upper($current), $kind));
            $result[] = array_values(array_diff($new, $old))[0] ?? $new[0] ?? $old[0] ?? $default;
        }

        return $result;
    }
}
