<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Only one Daily and one Weekly may exist per faction and start day. Two generator runs at the same moment
     * (e.g. two schedulers, or a manual run while the scheduled one runs) could both see "missing" and both create one.
     *
     * - Adds the column "slot" (start day for Daily/Weekly, NULL for Event challenges, which may share a start time)
     *   with a unique index over type, faction and slot, so the database refuses a second one.
     * - Removes the duplicates that already exist. The kept challenge is the one players have claimed or progressed
     *   the most; the progress and claims of the removed ones are merged into it, so nobody loses anything.
     */
    public function up(): void
    {
        Schema::table('timed_challenges', function (Blueprint $table) {
            $table->string('slot', 10)->nullable()->after('end_time');
        });

        $groups = [];
        DB::table('timed_challenges')
            ->whereIn('type', ['Daily', 'Weekly'])
            ->orderBy('id')
            ->each(function ($challenge) use (&$groups) {
                $slot = Carbon::parse($challenge->start_time)->format('Y-m-d');
                $groups[$challenge->type.'|'.$challenge->faction.'|'.$slot][] = $challenge->id;
            });

        foreach ($groups as $key => $ids) {
            $slot = explode('|', $key)[2];

            if (count($ids) > 1)
                $ids = [$this->mergeDuplicates($ids)];

            DB::table('timed_challenges')->where('id', $ids[0])->update(['slot' => $slot]);
        }

        Schema::table('timed_challenges', function (Blueprint $table) {
            $table->unique(['type', 'faction', 'slot'], 'timed_challenges_unique_slot');
        });
    }

    /**
     * @param int[] $ids Challenges of the same type, faction and start day.
     * @return int The id of the kept challenge.
     */
    protected function mergeDuplicates(array $ids): int
    {
        $scores = DB::table('player_data_timed_challenge')
            ->whereIn('timed_challenge_id', $ids)
            ->groupBy('timed_challenge_id')
            ->selectRaw('timed_challenge_id, SUM(CASE WHEN claimed THEN 1 ELSE 0 END) AS claims, SUM(progress) AS progress')
            ->get()
            ->keyBy('timed_challenge_id');

        $keep = collect($ids)->sortBy([
            fn ($a, $b) => ($scores[$b]->claims ?? 0) <=> ($scores[$a]->claims ?? 0),
            fn ($a, $b) => ($scores[$b]->progress ?? 0) <=> ($scores[$a]->progress ?? 0),
            fn ($a, $b) => $a <=> $b,
        ])->first();

        foreach ($ids as $id) {
            if ($id === $keep)
                continue;

            DB::table('player_data_timed_challenge')
                ->where('timed_challenge_id', $id)
                ->orderBy('player_data_id')
                ->each(function ($row) use ($keep) {
                    $kept = DB::table('player_data_timed_challenge')
                        ->where('timed_challenge_id', $keep)
                        ->where('player_data_id', $row->player_data_id)
                        ->first();

                    if ($kept === null) {
                        DB::table('player_data_timed_challenge')->insert([
                            'timed_challenge_id' => $keep,
                            'player_data_id' => $row->player_data_id,
                            'progress' => $row->progress,
                            'claimed' => $row->claimed,
                            'created_at' => $row->created_at,
                            'updated_at' => $row->updated_at,
                        ]);
                        return;
                    }

                    DB::table('player_data_timed_challenge')
                        ->where('timed_challenge_id', $keep)
                        ->where('player_data_id', $row->player_data_id)
                        ->update([
                            'progress' => max($kept->progress, $row->progress),
                            'claimed' => $kept->claimed || $row->claimed,
                        ]);
                });

            // The pivot rows of the removed challenge go with it (cascadeOnDelete).
            DB::table('timed_challenges')->where('id', $id)->delete();
        }

        return $keep;
    }

    public function down(): void
    {
        Schema::table('timed_challenges', function (Blueprint $table) {
            $table->dropUnique('timed_challenges_unique_slot');
            $table->dropColumn('slot');
        });
    }
};
