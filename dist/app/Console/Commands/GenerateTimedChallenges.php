<?php

namespace App\Console\Commands;

use App\Classes\Factory\TimedChallengeFactory;
use App\Enums\Game\ChallengeType;
use App\Enums\Game\Faction;
use App\Enums\Game\RewardType;
use App\Exceptions\TimedChallengeFactoryException;
use App\Http\Responses\Api\General\Reward;
use App\Models\Game\TimedChallenge;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class GenerateTimedChallenges extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:generate-timed-challenges';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate the Daily and Weekly challenges for the upcoming day/week';

    const INTERVAL_HOUR = 21;
    const INTERVAL_MINUTE = 0;

    const WEEKLY_INTERVAL_DAY = 'tuesday';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $dailyToday = Carbon::today();
        $dailyToday->setTime(static::INTERVAL_HOUR, static::INTERVAL_MINUTE);

        // Put the current Daily a day in the past when the current time the job runs is still before the new Daily
        if(Carbon::now()->isBefore($dailyToday))
            $dailyToday->subDay();

        $dailyTomorrow = $dailyToday->copy()->addDay();
        $currentWeekly = Carbon::parse('last '.static::WEEKLY_INTERVAL_DAY);
        $currentWeekly->setTime(static::INTERVAL_HOUR, static::INTERVAL_MINUTE);
        $nextWeekly = $currentWeekly->copy()->addWeek();

        $dailys = [$dailyToday, $dailyTomorrow];
        $weeklys = [$currentWeekly, $nextWeekly];

        $log = Log::channel('challengeCreation');

        foreach ([Faction::Hunter, Faction::Runner] as $faction) {
            foreach ($dailys as $time)
                $this->createIfMissing($time, $faction, ChallengeType::Daily, $log);

            foreach ($weeklys as $time)
                $this->createIfMissing($time, $faction, ChallengeType::Weekly, $log);
        }
    }

    protected function createIfMissing(Carbon $time, Faction $faction, ChallengeType $type, $log): void
    {
        $exists = TimedChallenge::whereDate('start_time', $time)
            ->where('type', $type)
            ->where('faction', $faction)
            ->exists();

        if ($exists)
            return;

        $endTime = $type === ChallengeType::Daily ? $time->copy()->addDay() : $time->copy()->addWeek();

        // Blueprints of every other challenge (any type, any faction) that is active during this one.
        $excludedBlueprints = TimedChallenge::where('start_time', '<', $endTime)
            ->where('end_time', '>', $time)
            ->pluck('blueprint_path')
            ->all();

        try {
            $challenge = TimedChallengeFactory::makeChallenge($time, $faction, $type, $excludedBlueprints);
            $challenge->save();
            $log->info("Created {$type->value} {$faction->value} challenge {$challenge->id}: {$challenge->blueprint_path} ({$challenge->start_time} - {$challenge->end_time})");
        } catch (TimedChallengeFactoryException $e) {
            $log->error($e->getMessage());
        }
    }
}
