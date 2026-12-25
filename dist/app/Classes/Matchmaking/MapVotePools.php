<?php

namespace App\Classes\Matchmaking;

use App\Models\Game\Matchmaking\ArenaMap;
use App\Models\Game\Matchmaking\MatchConfiguration;
use App\Models\Game\Matchmaking\MatchConfigurationMap;

/**
 * The maps each match configuration of the game can be played on, for the map vote.
 *
 * The game has one match configuration asset per mode and map for this ("<Config>_Map_<Biome>", generated from the
 * mode's own asset whose biome list they replace by the one biome). This list names them: match configuration asset
 * => biome => how often the game itself picks that biome in this mode. It has to change together with the game files.
 */
class MapVotePools
{
    public const ASSET_FOLDER = '/Game/Configuration/MatchConfig/';

    public const POOLS = [
        'MatchConfig_Rebirth_1v4' => ['Biome_DES_OilField_Dusk' => 1, 'Biome_DES_GoldRush_Dusk' => 1, 'Biome_DES_Mayan_Sandstorm' => 1, 'Biome_ARC_BlastFurnace' => 2, 'Biome_ARC_Expedition' => 2, 'Biome_FOR_SandStorm' => 1, 'Biome_WA_Cemetery_SummerNight' => 1, 'Biome_WA_Rivers_AutumnDay' => 1, 'Biome_WA_OG' => 2],
        'MatchConfig_Rebirth_1v4_CapturePoint' => ['Biome_DES_OilField_Dusk' => 1, 'Biome_DES_GoldRush_Dusk' => 1, 'Biome_DES_Mayan_Sandstorm' => 1, 'Biome_ARC_BlastFurnace' => 2, 'Biome_ARC_Expedition' => 2, 'Biome_FOR_SandStorm' => 1, 'Biome_WA_Cemetery_SummerNight' => 1, 'Biome_WA_Rivers_AutumnDay' => 1],
        'MatchConfig_Rebirth_1v4_GatherAndDeliver' => ['Biome_DES_OilField_Dusk' => 1, 'Biome_DES_GoldRush_Dusk' => 1, 'Biome_DES_Mayan_Sandstorm' => 1, 'Biome_ARC_BlastFurnace' => 2, 'Biome_ARC_Expedition' => 2, 'Biome_FOR_SandStorm' => 1, 'Biome_WA_Cemetery_SummerNight' => 1, 'Biome_WA_Rivers_AutumnDay' => 1],
        'MatchConfig_Rebirth_1v4_TurretCarnage' => ['Biome_DES_OilField_Dusk' => 1, 'Biome_DES_GoldRush_Dusk' => 1, 'Biome_DES_Mayan_Sandstorm' => 1, 'Biome_ARC_BlastFurnace' => 2, 'Biome_ARC_Expedition' => 2, 'Biome_FOR_SandStorm' => 1, 'Biome_WA_Cemetery_SummerNight' => 1, 'Biome_WA_Rivers_AutumnDay' => 1],
        'MatchConfig_Rebirth_1v5' => ['Biome_WA_Cemetery_SummerNight' => 1, 'Biome_DES_OilField_Dusk' => 1, 'Biome_FOR_SnowStorm' => 1, 'Biome_WA_Rivers_AutumnDay' => 1, 'Biome_DES_Mayan_Sandstorm' => 1, 'Biome_ARC_BlastFurnace' => 1, 'Biome_DES_GoldRush_Dusk' => 1, 'Biome_ARC_Expedition' => 1, 'Biome_FOR_SandStorm' => 1, 'Biome_WA_OG' => 2],
        'MatchConfig_Rebirth_1v5_CapturePoint' => ['Biome_WA_Cemetery_SummerNight' => 1, 'Biome_DES_OilField_Dusk' => 1, 'Biome_FOR_SnowStorm' => 1, 'Biome_WA_Rivers_AutumnDay' => 1, 'Biome_DES_Mayan_Sandstorm' => 1, 'Biome_ARC_BlastFurnace' => 1, 'Biome_DES_GoldRush_Dusk' => 1, 'Biome_ARC_Expedition' => 1, 'Biome_FOR_SandStorm' => 1],
        'MatchConfig_Rebirth_1v5_GatherAndDeliver' => ['Biome_WA_Cemetery_SummerNight' => 1, 'Biome_DES_OilField_Dusk' => 1, 'Biome_FOR_SnowStorm' => 1, 'Biome_WA_Rivers_AutumnDay' => 1, 'Biome_DES_Mayan_Sandstorm' => 1, 'Biome_ARC_BlastFurnace' => 1, 'Biome_DES_GoldRush_Dusk' => 1, 'Biome_ARC_Expedition' => 1, 'Biome_FOR_SandStorm' => 1],
        'MatchConfig_Rebirth_1v5_TurretCarnage' => ['Biome_WA_Cemetery_SummerNight' => 1, 'Biome_DES_OilField_Dusk' => 1, 'Biome_FOR_SnowStorm' => 1, 'Biome_WA_Rivers_AutumnDay' => 1, 'Biome_DES_Mayan_Sandstorm' => 1, 'Biome_ARC_BlastFurnace' => 1, 'Biome_DES_GoldRush_Dusk' => 1, 'Biome_ARC_Expedition' => 1, 'Biome_FOR_SandStorm' => 1],
        'MatchConfig_Rebirth_1v6' => ['Biome_DES_OilField_Dusk' => 1, 'Biome_DES_GoldRush_Dusk' => 1, 'Biome_DES_Mayan_Sandstorm' => 1, 'Biome_ARC_BlastFurnace' => 2, 'Biome_FOR_SnowStorm' => 2, 'Biome_ARC_Expedition' => 1, 'Biome_FOR_SandStorm' => 1, 'Biome_WA_Cemetery_SummerNight' => 1, 'Biome_WA_Rivers_AutumnDay' => 1, 'Biome_WA_OG' => 2],
        'MatchConfig_Rebirth_1v6_CapturePoint' => ['Biome_DES_OilField_Dusk' => 1, 'Biome_DES_GoldRush_Dusk' => 1, 'Biome_DES_Mayan_Sandstorm' => 1, 'Biome_ARC_BlastFurnace' => 2, 'Biome_FOR_SnowStorm' => 2, 'Biome_ARC_Expedition' => 1, 'Biome_FOR_SandStorm' => 1, 'Biome_WA_Cemetery_SummerNight' => 1, 'Biome_WA_Rivers_AutumnDay' => 1],
        'MatchConfig_Rebirth_1v6_GatherAndDeliver' => ['Biome_DES_OilField_Dusk' => 1, 'Biome_DES_GoldRush_Dusk' => 1, 'Biome_DES_Mayan_Sandstorm' => 1, 'Biome_ARC_BlastFurnace' => 2, 'Biome_FOR_SnowStorm' => 2, 'Biome_ARC_Expedition' => 1, 'Biome_FOR_SandStorm' => 1, 'Biome_WA_Cemetery_SummerNight' => 1, 'Biome_WA_Rivers_AutumnDay' => 1],
        'MatchConfig_Rebirth_1v6_TurretCarnage' => ['Biome_DES_OilField_Dusk' => 1, 'Biome_DES_GoldRush_Dusk' => 1, 'Biome_DES_Mayan_Sandstorm' => 1, 'Biome_ARC_BlastFurnace' => 2, 'Biome_FOR_SnowStorm' => 2, 'Biome_ARC_Expedition' => 1, 'Biome_FOR_SandStorm' => 1, 'Biome_WA_Cemetery_SummerNight' => 1, 'Biome_WA_Rivers_AutumnDay' => 1],
    ];

    /**
     * The match configuration asset that plays a mode on one map.
     */
    public static function assetPath(string $configuration, string $biome): string
    {
        $name = $configuration.'_Map_'.substr($biome, strlen('Biome_'));

        return self::ASSET_FOLDER.$name.'.'.$name;
    }

    /**
     * Gives every match configuration the maps the game files have for it. Maps a configuration has already keep their
     * weight (it is set on the Match Configuration page); only their asset is put right.
     *
     * @return int number of maps added
     */
    public static function sync(): int
    {
        $maps = ArenaMap::all()->keyBy('biome');
        $added = 0;

        foreach (MatchConfiguration::all() as $configuration) {
            // "/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v6.MatchConfig_Rebirth_1v6"
            $name = substr(strrchr($configuration->asset_path, '.') ?: '', 1);

            foreach (self::POOLS[$name] ?? [] as $biome => $weight) {
                $map = $maps->get($biome);
                if ($map === null)
                    continue;

                $entry = MatchConfigurationMap::firstOrNew(['match_configuration_id' => $configuration->id, 'arena_map_id' => $map->id]);
                if (! $entry->exists) {
                    $entry->weight = $weight;
                    $added++;
                }
                $entry->asset_path = self::assetPath($name, $biome);
                $entry->save();
            }
        }

        return $added;
    }
}
