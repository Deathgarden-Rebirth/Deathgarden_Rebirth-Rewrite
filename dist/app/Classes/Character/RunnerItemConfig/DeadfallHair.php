<?php

namespace App\Classes\Character\RunnerItemConfig;

/**
 * Deadfall's hair (Appearance tab in the Loadout): one hairstyle and one hair color are always equipped.
 * Every player owns all of them, see CharacterData::grantDeadfallHair.
 */
final class DeadfallHair
{
    public const DEFAULT_STYLE = '7A592BFC20D35C7D8D67C95B4927F2D5';

    public const DEFAULT_COLOR = '9FB265EA280250E3999FA9A31D02A6F9';

    public const STYLES = [
        '4695EB6F46E25AC7AB6837178BFFAC72', // RN_RUNNER_Hair_VeryShort_Item
        '35C86789377F59B89641E6EC4C11F39B', // RN_RUNNER_Hair_Short_Item
        'E1505D49A88455C5BD296435C3DED094', // RN_RUNNER_Hair_Punk_Item
        self::DEFAULT_STYLE,                // RN_RUNNER_Hair_Braid_Item
        'C0F441B91C7950FE9837EDDE58846CCA', // RN_RUNNER_Hair_Bun_Item
        '50A25D3AD20956E7A0CF5B9995BD657E', // RN_RUNNER_Hair_Afro_Item
    ];

    public const COLORS = [
        '04A4627BC56A5B0DB887B6D7A9948771', // RN_RUNNER_HairColor_Auburn_Item
        '1565708FD2E25946A3FCB91AC66C8EFD', // RN_RUNNER_HairColor_Black_Item
        '77A5EF6E13FB5E01BCD00C636846F361', // RN_RUNNER_HairColor_Blond_Item
        self::DEFAULT_COLOR,                // RN_RUNNER_HairColor_Brown_Item
        '59CCD937C96259D1A9A5CD1398CC36F5', // RN_RUNNER_HairColor_Gray_Item
        '4EF74EC433AF559DAA375E9416D4224D', // RN_RUNNER_HairColor_Red_Item
        'DC5C5F8CF7D05447B61D47D367916989', // RN_RUNNER_HairColor_White_Item
    ];

    /**
     * @return string[] every hairstyle and hair color (hex, upper case)
     */
    public static function all(): array
    {
        return [...self::STYLES, ...self::COLORS];
    }

    /**
     * Makes sure that the equipment contains exactly one hairstyle and one hair color. For each of the two the first
     * match wins: the new equipment (if it holds several, one that is not equipped yet), what is equipped now, the default.
     *
     * @param string[] $equipment hex ids that should be equipped
     * @param string[] $current hex ids that are equipped now
     * @return string[] hex ids, the other items unchanged
     */
    public static function complete(array $equipment, array $current = []): array
    {
        $upper = fn (array $hexIds) => array_map('strtoupper', array_values($hexIds));
        $result = array_values(array_filter($equipment, fn ($hexId) => !in_array(strtoupper($hexId), self::all(), true)));

        foreach ([[self::STYLES, self::DEFAULT_STYLE], [self::COLORS, self::DEFAULT_COLOR]] as [$kind, $default]) {
            $new = array_values(array_intersect($upper($equipment), $kind));
            $old = array_values(array_intersect($upper($current), $kind));
            $result[] = array_values(array_diff($new, $old))[0] ?? $new[0] ?? $old[0] ?? $default;
        }

        return $result;
    }
}
