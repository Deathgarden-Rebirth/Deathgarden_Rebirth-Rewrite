<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Map vote: after a match is found the players vote on the map before the Hunter opens the lobby.
 * - arena_maps: the maps players know by name, with the tag and currency bonus shown on the vote card.
 * - match_configuration_maps: the maps a match configuration (game mode and lobby size) can be played on. Each entry
 *   names the match configuration asset of the game that plays this mode on exactly this map.
 * - games / game_user: the vote of a match and what each player voted.
 */
return new class extends Migration
{
    /** Biome asset of the game => [key, name, group]. Weather variants of one map share the group. */
    public const MAPS = [
        'Biome_ARC_BlastFurnace' => ['fire-in-the-sky', 'Fire in the Sky', 'fire-in-the-sky'],
        'Biome_ARC_Expedition' => ['desperate-expedition', 'Desperate Expedition', 'desperate-expedition'],
        'Biome_DES_City_SandStorm' => ['barren-city', 'Barren City', 'barren-city'],
        'Biome_DES_GoldRush_Dusk' => ['gold-rush', 'Gold Rush', 'gold-rush'],
        'Biome_DES_Mayan_Sandstorm' => ['dust-and-blood', 'Dust & Blood', 'dust-and-blood'],
        'Biome_DES_OilField_Dusk' => ['blowout', 'Blowout', 'blowout'],
        'Biome_FOR_AutumnDay' => ['forest-citadel-autumn', 'Forest Citadel (Autumn)', 'forest-citadel'],
        'Biome_FOR_SandStorm' => ['forest-citadel-sandstorm', 'Forest Citadel (Sandstorm)', 'forest-citadel'],
        'Biome_FOR_SnowStorm' => ['forest-citadel-snowstorm', 'Forest Citadel (Snowstorm)', 'forest-citadel'],
        'Biome_RUI_SummerDay' => ['first-strike', 'First Strike', 'first-strike'],
        'Biome_WA_Cemetery_SummerNight' => ['echoes-from-the-past', 'Echoes From The Past', 'echoes-from-the-past'],
        'Biome_WA_Rivers_AutumnDay' => ['salt-creek', 'Salt Creek', 'salt-creek'],
        'Biome_WA_OG' => ['enclaves-monument', 'Enclaves Monument', 'enclaves-monument'],
    ];

    public function up(): void
    {
        // Every step checks what is already there: MySQL keeps the tables and columns of a run that stopped half way,
        // so the migration has to be able to run again on such a database.
        if (!Schema::hasTable('arena_maps')) {
            Schema::create('arena_maps', function (Blueprint $table) {
                $table->id();
                $table->string('key', 60)->unique();
                $table->string('name', 80);
                $table->string('biome', 120)->unique();
                $table->string('map_group', 60);
                $table->string('tag', 20)->nullable();
                $table->string('bonus_currency', 20)->nullable();
                $table->unsignedInteger('bonus_amount')->default(0);
                $table->timestamps();
            });
        }

        // Nothing refers to this table. A copy left by a stopped run has no unique key yet and no rows: build it again
        if (!Schema::hasColumn('games', 'vote_candidates')) {
            Schema::dropIfExists('match_configuration_maps');
        }

        if (!Schema::hasTable('match_configuration_maps')) {
            Schema::create('match_configuration_maps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('match_configuration_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
                $table->foreignId('arena_map_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
                $table->string('asset_path', 300);
                $table->unsignedInteger('weight')->default(1);
                $table->timestamps();
                // Named by hand: the name Laravel builds from the table and columns is longer than the 64 characters MySQL allows
                $table->unique(['match_configuration_id', 'arena_map_id'], 'match_configuration_maps_pair_unique');
            });
        }

        if (!Schema::hasColumn('games', 'vote_candidates')) {
            Schema::table('games', function (Blueprint $table) {
                // Ids of the match_configuration_maps on the vote cards, in card order. Null: this match has no vote
                $table->json('vote_candidates')->nullable();
                $table->timestamp('vote_ends_at')->nullable();
                $table->json('vote_result')->nullable();
                // Until then the players see the result and the match is held back
                $table->timestamp('vote_release_at')->nullable();
                $table->foreignId('arena_map_id')->nullable()->constrained()->nullOnDelete();
                // The match configuration asset of the voted map, sent to the game instead of the configuration's own
                $table->string('match_asset_path', 300)->nullable();
            });
        }

        if (!Schema::hasColumn('game_user', 'map_vote')) {
            Schema::table('game_user', function (Blueprint $table) {
                $table->unsignedTinyInteger('map_vote')->nullable();
                $table->boolean('map_vote_ready')->default(false);
            });
        }

        if (Schema::hasTable('archived_games') && !Schema::hasColumn('archived_games', 'arena_map')) {
            Schema::table('archived_games', function (Blueprint $table) {
                $table->string('arena_map', 80)->nullable();
            });
        }

        $now = now();
        foreach (self::MAPS as $biome => [$key, $name, $group]) {
            if (DB::table('arena_maps')->where('biome', $biome)->exists()) {
                continue;
            }

            DB::table('arena_maps')->insert([
                'key' => $key, 'name' => $name, 'biome' => $biome, 'map_group' => $group, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('archived_games') && Schema::hasColumn('archived_games', 'arena_map')) {
            Schema::table('archived_games', function (Blueprint $table) {
                $table->dropColumn('arena_map');
            });
        }

        Schema::table('game_user', function (Blueprint $table) {
            $table->dropColumn(['map_vote', 'map_vote_ready']);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropConstrainedForeignId('arena_map_id');
            $table->dropColumn(['vote_candidates', 'vote_ends_at', 'vote_result', 'vote_release_at', 'match_asset_path']);
        });

        Schema::dropIfExists('match_configuration_maps');
        Schema::dropIfExists('arena_maps');
    }
};
