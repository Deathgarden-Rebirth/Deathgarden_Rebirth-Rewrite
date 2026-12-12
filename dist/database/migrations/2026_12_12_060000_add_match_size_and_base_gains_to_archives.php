<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * For Match Analytics: the match configuration size of a game (the game row is deleted after the match) and the
     * experience and currencies a player earned without match bonuses. Both are only known for games archived from now on.
     */
    public function up(): void
    {
        Schema::table('archived_games', function (Blueprint $table) {
            $table->unsignedTinyInteger('hunters')->nullable()->after('dominant_faction');
            $table->unsignedTinyInteger('runners')->nullable()->after('hunters');
        });

        Schema::table('archived_player_progressions', function (Blueprint $table) {
            $table->integer('base_experience')->nullable()->after('gained_currency_c');
            $table->integer('base_currency_a')->nullable()->after('base_experience');
            $table->integer('base_currency_b')->nullable()->after('base_currency_a');
            $table->integer('base_currency_c')->nullable()->after('base_currency_b');
        });
    }

    public function down(): void
    {
        Schema::table('archived_games', function (Blueprint $table) {
            $table->dropColumn(['hunters', 'runners']);
        });

        Schema::table('archived_player_progressions', function (Blueprint $table) {
            $table->dropColumn(['base_experience', 'base_currency_a', 'base_currency_b', 'base_currency_c']);
        });
    }
};
