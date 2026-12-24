<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Scavengers => name of the match configuration asset */
    private const LUNAR_NEW_YEAR = [
        4 => 'MatchConfig_Rebirth_1v4_LunarNewYear',
        5 => 'MatchConfig_Rebirth_1v5_LunarNewYear',
        6 => 'MatchConfig_Rebirth_1v6_LunarNewYear',
    ];

    /**
     * Match configurations that are only played while their seasonal event runs, and the ones of the Lunar New Year.
     */
    public function up(): void
    {
        Schema::table('match_configurations', function (Blueprint $table) {
            // SeasonalEvent value, null for configurations of the normal rotation
            $table->string('seasonal_event', 32)->nullable();
        });

        foreach (self::LUNAR_NEW_YEAR as $runners => $asset) {
            $path = "/Game/Configuration/MatchConfig/$asset.$asset";
            $values = ['seasonal_event' => 'LunarNewYear', 'enabled' => true, 'updated_at' => now()];

            // Somebody may have added it by hand to test the map
            if (DB::table('match_configurations')->where('asset_path', $path)->update($values) > 0) {
                continue;
            }

            DB::table('match_configurations')->insert($values + [
                'name' => "Lunar New Year - 1v$runners",
                'asset_path' => $path,
                'weight' => 100,
                'hunters' => 1,
                'runners' => $runners,
                'created_at' => now(),
            ]);
        }
    }

    /**
     * Without the column the event's configurations would be in the normal rotation, so they are switched off.
     * They are not deleted: archived games can refer to them.
     */
    public function down(): void
    {
        DB::table('match_configurations')->whereNotNull('seasonal_event')->update(['enabled' => false]);

        Schema::table('match_configurations', function (Blueprint $table) {
            $table->dropColumn('seasonal_event');
        });
    }
};
