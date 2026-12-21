<?php

use App\Classes\Factory\TimedChallengeFactory;
use App\Enums\Game\ChallengeType;
use App\Enums\Game\Faction;
use App\Models\Game\TimedChallenge;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
    DB::purge('sqlite');

    Schema::create('timed_challenges', function (Blueprint $table) {
        $table->id();
        $table->string('type');
        $table->string('blueprint_path');
        $table->string('faction');
        $table->integer('completion_value');
        $table->datetime('start_time');
        $table->datetime('end_time');
        $table->json('rewards')->nullable();
        $table->timestamps();
    });
    Schema::create('player_data_timed_challenge', function (Blueprint $table) {
        $table->foreignId('timed_challenge_id')->constrained()->cascadeOnDelete();
        $table->unsignedBigInteger('player_data_id');
        $table->unsignedInteger('progress')->default(0);
        $table->boolean('claimed')->default(false);
        $table->timestamps();
        $table->unique(['timed_challenge_id', 'player_data_id'], 'unique_primary');
    });
});

function rawChallenge(string $type, string $faction, string $start, string $blueprint = '/Game/Challenges/Challenge_JustPlay.Challenge_JustPlay'): int
{
    return DB::table('timed_challenges')->insertGetId([
        'type' => $type, 'faction' => $faction, 'blueprint_path' => $blueprint, 'completion_value' => 5,
        'start_time' => $start, 'end_time' => Carbon::parse($start)->addDay()->toDateTimeString(),
        'rewards' => '[]', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function progress(int $challenge, int $player, int $progress, bool $claimed = false): void
{
    DB::table('player_data_timed_challenge')->insert([
        'timed_challenge_id' => $challenge, 'player_data_id' => $player, 'progress' => $progress, 'claimed' => $claimed,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('removes existing duplicates and keeps every player\'s progress', function () {
    $a = rawChallenge('Daily', 'Hunter', '2026-12-21 21:00:00');
    $b = rawChallenge('Daily', 'Hunter', '2026-12-21 21:00:00');
    $runner = rawChallenge('Daily', 'Runner', '2026-12-21 21:00:00');
    $event1 = rawChallenge('Event', 'Runner', '2026-12-22 21:00:00');
    $event2 = rawChallenge('Event', 'Runner', '2026-12-22 21:00:00', '/Game/Other.Other');

    progress($a, 1, 3);
    progress($b, 1, 5, true);   // b has the claim, so b is kept
    progress($b, 2, 1);
    progress($a, 3, 4);

    (require database_path('migrations/2026_12_21_230000_unique_daily_weekly_timed_challenges.php'))->up();

    expect(DB::table('timed_challenges')->where('type', 'Daily')->where('faction', 'Hunter')->pluck('id')->all())->toBe([$b])
        ->and(DB::table('timed_challenges')->where('type', 'Event')->count())->toBe(2)
        ->and(DB::table('timed_challenges')->where('id', $runner)->value('slot'))->toBe('2026-12-21')
        ->and(DB::table('timed_challenges')->where('id', $event1)->value('slot'))->toBeNull();

    $rows = DB::table('player_data_timed_challenge')->where('timed_challenge_id', $b)->orderBy('player_data_id')->get();
    expect($rows->pluck('player_data_id')->all())->toBe([1, 2, 3])
        ->and((int) $rows[0]->progress)->toBe(5)->and((bool) $rows[0]->claimed)->toBeTrue()
        ->and((int) $rows[2]->progress)->toBe(4)
        ->and(DB::table('player_data_timed_challenge')->where('timed_challenge_id', $a)->count())->toBe(0);
});

it('refuses a second Daily for the same faction and day, but not a second Event', function () {
    (require database_path('migrations/2026_12_21_230000_unique_daily_weekly_timed_challenges.php'))->up();

    $start = Carbon::parse('2026-12-21 21:00:00');
    TimedChallengeFactory::makeChallenge($start->copy(), Faction::Hunter, ChallengeType::Daily)->save();
    TimedChallengeFactory::makeChallenge($start->copy(), Faction::Runner, ChallengeType::Daily)->save();
    TimedChallengeFactory::makeChallenge($start->copy(), Faction::Hunter, ChallengeType::Weekly)->save();

    expect(fn () => TimedChallengeFactory::makeChallenge($start->copy(), Faction::Hunter, ChallengeType::Daily)->save())
        ->toThrow(UniqueConstraintViolationException::class);

    rawChallenge('Event', 'Runner', '2026-12-21 21:00:00');
    rawChallenge('Event', 'Runner', '2026-12-21 21:00:00', '/Game/Other.Other');
    expect(TimedChallenge::where('type', ChallengeType::Event)->count())->toBe(2);
});

it('creates exactly one Daily and one Weekly per faction and period, however often it runs', function () {
    (require database_path('migrations/2026_12_21_230000_unique_daily_weekly_timed_challenges.php'))->up();
    Carbon::setTestNow('2026-12-21 22:10:00');

    Artisan::call('app:generate-timed-challenges');
    Artisan::call('app:generate-timed-challenges');
    Carbon::setTestNow('2026-12-21 23:00:00');
    Artisan::call('app:generate-timed-challenges');

    foreach ([Faction::Hunter, Faction::Runner] as $faction) {
        foreach ([ChallengeType::Daily, ChallengeType::Weekly] as $type) {
            $slots = TimedChallenge::where('type', $type)->where('faction', $faction)->pluck('slot');
            expect($slots->count())->toBe(2)->and($slots->unique()->count())->toBe(2);
        }

        // what the game gets: one current Daily and one current Weekly per faction
        expect(TimedChallenge::currentChallenges()->where('faction', $faction)->where('type', ChallengeType::Daily)->count())->toBe(1)
            ->and(TimedChallenge::currentChallenges()->where('faction', $faction)->where('type', ChallengeType::Weekly)->count())->toBe(1);
    }

    Carbon::setTestNow();
});
