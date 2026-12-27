<?php

namespace App\Classes\Character\HunterItemConfig;

/**
 * OG Deathgarden emblems for the Hunter Emblem slot. As in OG Deathgarden they are shown on the weapon
 * (OG-style weapon skins only, the Bloodharvest skins have no emblem decal in their material).
 */
final class HunterEmblems
{
    // HT_DEFT_001_Logo000: "No Emblem", the only emblem in the live catalog, equipped by default.
    // Every id that is handed out or equipped by default must exist in the catalog_items table: attaching a
    // missing one fails on the foreign key and breaks initOrGetGroups, so players can't log in.
    public const DEFAULT_EMBLEM = '4845CB3F49B8AA6BF81F4991625008B7';

    // Emblems that are not in the live catalog, and the emblem that replaces them if one is still equipped
    public const RETIRED = [
        'FF73528348082487BD0DD1A4C2655010' => self::DEFAULT_EMBLEM, // RN_DEFT_001_Logo001: Rookie, same picture as Default
        '421DF6894B77B69231C937BBE1E23087' => self::DEFAULT_EMBLEM, // RN_DEFT_001_Logo002: Groundbreaker, same picture as Rebuild
    ];

    // Emblems that are also a Weapon Charm: on a Hunter the client hangs the charm on the guns, on a Scavenger it is
    // the normal emblem. They can be equipped and stay equipped, but nobody gets them for free or by default (they are
    // rewards for challenges, events etc.), so a catalog without them does not break the login. The game's cosmetic
    // vendor shows one of them only if the player owns it or if it has a price or a required challenge in the catalog.
    public const WEAPON_CHARMS = [
        '6CA2318A4F1AC10A4534D0AF249276BA', // HT_DEFT_001_Logo002: Rebuild
        '8F6127EF450E9492299542B60BCC1FE1', // HT_DEFT_001_Logo003: Silent Victory
        '2EDA9E444F1CD5F2DCB4448011C28F85', // HT_PROG_001_Logo003: Deadpan
        '68B6C68B4067E3A5D5848C9336A0C872', // HT_PROG_001_Logo005: Avalanche
        '1BE5294A4DF08EB2D4AB519B216BB35A', // HT_PROG_002_Logo001: Harmattan
        '3CDBB270419F3A3AB20BAFA0FB34CED2', // HT_PROG_002_Logo002: Bloodhound
        'B8E5FF814AA6599D92F166AF882C4AB8', // HT_PROG_002_Logo003: Cannibal
        '8F6D32EF477276323F17DA8BE82F0875', // HT_PROG_002_Logo005: Whistleblower
        '15B2959D48DB08AEF25E1EA41DA978F8', // HT_PROG_003_Logo001: Menhit
        '69F76C774907AADB9EE0EC94A7E195E9', // HT_PROG_003_Logo002: Betrayal
        '4C6DD230437E00624C391FBD7E2C8289', // HT_PROG_003_Logo003: Escalation
        '1CF0868342FA3B537D4755B72F64EFED', // HT_PROG_003_Logo004: Spearhead
        '9FB8BA994636B3C2C59B3EA932DC1B65', // HT_PROG_003_Logo005: The Firm
        '1744863548122CC9B86AD493E267254B', // RN_DEFT_001_Logo003: Sentinel
        '8BFBDF0E4F42E12BE8B15D8B8124003C', // RN_EVNT_001_Logo001: Developer
        'FD3D030747CDBF1503FA09BCB077CB0C', // RN_PROG_001_Logo001: The Power of Recon
        'F51723E845D43FE2AA1D08A3288A8F1B', // RN_PROG_001_Logo002: The Breakthrough
        '58B913DF47E057E874255296E760F75C', // RN_PROG_001_Logo003: Alliance
        '2EB1AD70407B06501C2AB686656F7D27', // RN_PROG_001_Logo004: Outpost
        'F2570FDC445682222333E5A49ACD08B2', // RN_PROG_001_Logo005: Turncoat
        '2124B3DC4D58DD318329CE9468379810', // RN_PROG_002_Logo001: Advances
        'F1EFD9F847432E39FF46C48FB551078E', // RN_PROG_002_Logo002: Cunning Plan
        '260C5D97402C7AFC210F2894468502F4', // RN_PROG_002_Logo003: Tactical Strike
        '9FBDB6D04DDDEF881E3516AE257500C9', // RN_PROG_002_Logo004: Joker
        '36646FB642D26685EED9879B9ADF7191', // RN_PROG_002_Logo005: Dark Motive
        '3B8CA6A24C6583E76A3C90865671AB08', // RN_PROG_003_Logo001: New Dawn
        '469E071C4FF087BD760BA9B5A6482BCF', // RN_PROG_003_Logo002: Immovable
        '92DCEC2E470D7BDEEF1A08B11B2A466F', // RN_PROG_003_Logo003: Bolt from the Blue
        '89770D3445B8879E5F55179BBBB7F65C', // RN_PROG_003_Logo004: Longhorn
        '1CA25CAC488F02551AD456A23C1FAD2F', // RN_PROG_003_Logo005: Blockade
    ];

    // The basic ones: every player owns them (see CharacterData::grantBasicEmblems), quality Basic in the catalog.
    // They must be in the catalog_items table before this list goes to a server.
    public const OWNED = [
        '409327B047F772D97FBFE8B6E1D251B3', // HT_DEFT_001_Logo001: Default
        '3C57824F484E59D54885B284CA8F3D57', // HT_PROG_001_Logo001: Sub-aqua
        '1C52EE43407478FB4B924DA5C288A083', // HT_PROG_001_Logo002: Swift Hunt
        'D8FA0E3B4321DEFB2A1551A8CC3AA7C5', // HT_PROG_001_Logo004: Emcee
        'A09F9BFC494215677B101EB79045D8F9', // HT_PROG_002_Logo004: Exodus
    ];

    // For everyone with a staff role (admin, moderator, playtester), see CharacterData::grantStaffEmblems
    public const STAFF = [
        '8BFBDF0E4F42E12BE8B15D8B8124003C', // RN_EVNT_001_Logo001: Developer
    ];

    /**
     * Every emblem id that can be equipped (hex, upper case), Runner and Hunter emblems alike.
     *
     * @return string[]
     */
    public static function all(): array
    {
        return [self::DEFAULT_EMBLEM, ...self::OWNED, ...self::WEAPON_CHARMS];
    }

    /**
     * A character wears one emblem. Keeps the first real emblem and drops the other ones, No Emblem included; No Emblem
     * only stays when it is the only one. Everything that is not an emblem stays as it is.
     *
     * @param string[] $hexIds
     * @return string[]
     */
    public static function keepOne(array $hexIds): array
    {
        $emblems = array_values(array_filter($hexIds, fn ($hexId) => static::isEmblem($hexId)));
        if (count($emblems) < 2)
            return array_values($hexIds);

        $real = array_values(array_filter($emblems, fn ($hexId) => strtoupper($hexId) !== self::DEFAULT_EMBLEM));
        $keep = $real[0] ?? $emblems[0];

        return [...array_values(array_filter($hexIds, fn ($hexId) => !static::isEmblem($hexId))), $keep];
    }

    /** Nothing to give away as a reward: No Emblem, the retired ones and the emblem of the staff. */
    public static function isReserved(string $hexId): bool
    {
        return in_array(strtoupper($hexId), [self::DEFAULT_EMBLEM, ...array_keys(self::RETIRED), ...self::STAFF], true);
    }

    public static function isEmblem(string $hexId): bool
    {
        return in_array(strtoupper($hexId), self::all(), true);
    }
}
