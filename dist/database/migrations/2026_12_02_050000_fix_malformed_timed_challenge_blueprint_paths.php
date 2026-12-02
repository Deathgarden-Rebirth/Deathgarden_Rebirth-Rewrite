<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Timed challenges created with the old Heal_Runner path ("...Challenge_Heal_Runner.") could not be
     * loaded by the client and were silently hidden in-game. Repair already generated rows.
     */
    public function up(): void
    {
        DB::table('timed_challenges')
            ->where('blueprint_path', 'like', '%.')
            ->orderBy('id')
            ->each(function ($challenge) {
                DB::table('timed_challenges')
                    ->where('id', $challenge->id)
                    ->update(['blueprint_path' => rtrim($challenge->blueprint_path, '.')]);
            });
    }

    public function down(): void
    {
        // Nothing to restore, the old paths were broken.
    }
};
