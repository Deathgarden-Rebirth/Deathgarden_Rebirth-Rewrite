<?php

use App\Classes\Matchmaking\MapVotePools;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Map vote: gives the match configurations their maps (see MapVotePools). A configuration added later gets them with
 * "Add the maps of the game files" on the Match Configuration page.
 */
return new class extends Migration
{
    public function up(): void
    {
        MapVotePools::sync();
    }

    public function down(): void
    {
        DB::table('match_configuration_maps')->delete();
    }
};
