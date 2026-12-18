<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The match configuration (game mode) of an archived game, for Match Analytics. The game row is deleted after the
     * match, so this is only known for games archived from now on.
     */
    public function up(): void
    {
        Schema::table('archived_games', function (Blueprint $table) {
            $table->unsignedBigInteger('match_configuration_id')->nullable()->after('runners');
            $table->string('match_configuration', 120)->nullable()->after('match_configuration_id');
        });
    }

    public function down(): void
    {
        Schema::table('archived_games', function (Blueprint $table) {
            $table->dropColumn(['match_configuration_id', 'match_configuration']);
        });
    }
};
