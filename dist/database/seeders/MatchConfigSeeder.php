<?php

namespace Database\Seeders;

use App\Enums\Game\SeasonalEvent;
use App\Models\Game\Matchmaking\MatchConfiguration;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MatchConfigSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('match_configurations')->delete();
        MatchConfiguration::Create([
            'name' => 'MatchConfig_Dev - 1v1',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v5.MatchConfig_Rebirth_1v5',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 1,
        ]);
        MatchConfiguration::Create([
            'name' => 'MatchConfig - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v5.MatchConfig_Rebirth_1v5',
            'enabled' => true,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'MatchConfig - 1v4',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v4.MatchConfig_Rebirth_1v4',
            'enabled' => true,
            'weight' => 40,
            'hunters' => 1,
            'runners' => 4,
        ]);
        MatchConfiguration::Create([
            'name' => 'MatchConfig - 1v6',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v6.MatchConfig_Rebirth_1v6',
            'enabled' => true,
            'weight' => 500,
            'hunters' => 1,
            'runners' => 6,
        ]);
        MatchConfiguration::Create([
            'name' => 'Curefew 1v5 - Slums',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_SLU_DownTown.MatchConfig_SLU_DownTown',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Frosthold Citadel',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_ARC_Fortress.MatchConfig_ARC_Fortress',
            'enabled' => false,
            'weight' => 50,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Fire in the Sky - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_ARC_BlastFurnace.MatchConfig_ARC_BlastFurnace',
            'enabled' => false,
            'weight' => 200,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Fire in the Sky - 2v10',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_ARC_BlastFurnace_2Hunters.MatchConfig_ARC_BlastFurnace_2Hunters',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 2,
            'runners' => 10,
        ]);
        MatchConfiguration::Create([
            'name' => 'Desperate Expedition - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_ARC_Expedition.MatchConfig_ARC_Expedition',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Desperate Expedition - 2v10',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_ARC_Expedition_2Hunters.MatchConfig_ARC_Expedition_2Hunters',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 2,
            'runners' => 10,
        ]);
        MatchConfiguration::Create([
            'name' => 'Scrap Yard - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_ARC_ScrapYard.MatchConfig_ARC_ScrapYard',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Scrap Yard - 2v10',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_ARC_ScrapYard_2Hunters.MatchConfig_ARC_ScrapYard_2Hunters',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 2,
            'runners' => 10,
        ]);
        MatchConfiguration::Create([
            'name' => 'Caves All - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_CAV_All.MatchConfig_CAV_All',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Caves All - 2v10',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_CAV_All_2Hunters.MatchConfig_CAV_All_2Hunters',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 2,
            'runners' => 10,
        ]);
        MatchConfiguration::Create([
            'name' => 'Barren City - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_DES_City.MatchConfig_DES_City',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Barren City - 2v10',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_DES_City_2Hunters.MatchConfig_DES_City_2Hunters',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 2,
            'runners' => 10,
        ]);
        MatchConfiguration::Create([
            'name' => 'Legions Rest - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_DES_Fortress.MatchConfig_DES_Fortress',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Legions Rest - 2v10',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_DES_Fortress_2Hunters.MatchConfig_DES_Fortress_2Hunters',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 2,
            'runners' => 10,
        ]);
        MatchConfiguration::Create([
            'name' => 'Gold Rush - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_DES_GoldRush.MatchConfig_DES_GoldRush',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Gold Rush 2v10 - 5 Needles',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_DES_GoldRush_2v10_5Needles.MatchConfig_DES_GoldRush_2v10_5Needles',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 2,
            'runners' => 10,
        ]);
        MatchConfiguration::Create([
            'name' => 'Dust & Blood - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_DES_Mayan.MatchConfig_DES_Mayan',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Dust & Blood 2v10 - 5 Needles',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_DES_Mayan_2v10_5Needles.MatchConfig_DES_Mayan_2v10_5Needles',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 2,
            'runners' => 10,
        ]);
        MatchConfiguration::Create([
            'name' => 'Blowout - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_DES_Oilfield.MatchConfig_DES_Oilfield',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Blowout - 2v10',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_DES_Oilfield_2Hunters.MatchConfig_DES_Oilfield_2Hunters',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 2,
            'runners' => 10,
        ]);
        MatchConfiguration::Create([
            'name' => 'Forest Citadel - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_JUN_Fortress.MatchConfig_JUN_Fortress',
            'enabled' => false,
            'weight' => 50,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Forest Citadel - 2v10',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_JUN_Fortress_2Hunters.MatchConfig_JUN_Fortress_2Hunters',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 2,
            'runners' => 10,
        ]);
        MatchConfiguration::Create([
            'name' => 'First Strike - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_RUI_All.MatchConfig_RUI_All',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'First Strike - 2v10',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_RUI_All_2Hunters.MatchConfig_RUI_All_2Hunters',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 2,
            'runners' => 10,
        ]);
        MatchConfiguration::Create([
            'name' => 'Echoes From The Past - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_WA_Cemetery.MatchConfig_WA_Cemetery',
            'enabled' => false,
            'weight' => 140,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Echoes From The Past - 2v10',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_WA_Cemetery_2Hunters.MatchConfig_WA_Cemetery_2Hunters',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 2,
            'runners' => 10,
        ]);
        MatchConfiguration::Create([
            'name' => 'Salt Creek - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_WA_Rivers.MatchConfig_WA_Rivers',
            'enabled' => true,
            'weight' => 200,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Salt Creek - 2v10',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_WA_Rivers_2Hunters.MatchConfig_WA_Rivers_2Hunters',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 2,
            'runners' => 10,
        ]);
        MatchConfiguration::Create([
            'name' => 'Enclaves Monument - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v5_OG.MatchConfig_Rebirth_1v5_OG',
            'enabled' => true,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Rebirth Capture - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v5_CapturePoint.MatchConfig_Rebirth_1v5_CapturePoint',
            'enabled' => false,
            'weight' => 200,
            'hunters' => 1,
            'runners' => 5,
        ]);
        MatchConfiguration::Create([
            'name' => 'Rebirth Capture - 1v4',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v4_CapturePoint.MatchConfig_Rebirth_1v4_CapturePoint',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 4,
        ]);
        MatchConfiguration::Create([
            'name' => 'Rebirth Capture - 1v6',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v6_CapturePoint.MatchConfig_Rebirth_1v6_CapturePoint',
            'enabled' => false,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 6,
        ]);
        MatchConfiguration::Create([
            'name' => 'Lunar New Year - 1v4',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v4_LunarNewYear.MatchConfig_Rebirth_1v4_LunarNewYear',
            'enabled' => true,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 4,
            'seasonal_event' => SeasonalEvent::LunarNewYear->value,
        ]);
        MatchConfiguration::Create([
            'name' => 'Lunar New Year - 1v5',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v5_LunarNewYear.MatchConfig_Rebirth_1v5_LunarNewYear',
            'enabled' => true,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 5,
            'seasonal_event' => SeasonalEvent::LunarNewYear->value,
        ]);
        MatchConfiguration::Create([
            'name' => 'Lunar New Year - 1v6',
            'asset_path' => '/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v6_LunarNewYear.MatchConfig_Rebirth_1v6_LunarNewYear',
            'enabled' => true,
            'weight' => 100,
            'hunters' => 1,
            'runners' => 6,
            'seasonal_event' => SeasonalEvent::LunarNewYear->value,
        ]);
    }
}
