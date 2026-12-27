<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A prestige level can give currency instead of an item (levels 5 to 8).
 */
return new class extends Migration
{
    // Every catalog import before this migration brought four levels per character
    const LEVELS_PER_IMPORT = 4;

    public function up(): void
    {
        Schema::table('prestige_rewards', function (Blueprint $table) {
            $table->uuid('catalog_item_id')->nullable()->change();
            $table->string('currency')->nullable();
        });

        // The import used to add the levels again each time, level 5 would then be a copy of level 1.
        // Only the ones of the last import stay.
        foreach (DB::table('catalog_prestige_rewards')->orderBy('id')->get(['id', 'catalog_item_id'])->groupBy('catalog_item_id') as $levels) {
            $old = $levels->pluck('id')->slice(0, -self::LEVELS_PER_IMPORT);
            if ($old->isEmpty())
                continue;
            DB::table('prestige_rewards')->whereIn('prestige_reward_id', $old)->delete();
            DB::table('catalog_prestige_rewards')->whereIn('id', $old)->delete();
        }
    }

    public function down(): void
    {
        DB::table('prestige_rewards')->whereNull('catalog_item_id')->delete();

        Schema::table('prestige_rewards', function (Blueprint $table) {
            $table->dropColumn('currency');
            $table->uuid('catalog_item_id')->nullable(false)->change();
        });
    }
};
