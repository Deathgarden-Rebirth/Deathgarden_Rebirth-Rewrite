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
use Illuminate\Database\UniqueConstraintViolationException;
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
    protected $signature = 'app:generate-timed-challenges
                            {--refresh-rewards : Give already generated Daily/Weekly challenges that have not started yet a new reward}
                            {--include-active : With --refresh-rewards, also change the challenges that are running right now}';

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
        if ($this->option('refresh-rewards')) {
            $this->refreshRewards();
            return;
        }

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

    /**
     * Challenges are generated ahead of time, so after changing the reward ranges in TimedChallengeFactory the
     * existing ones still have the old rewards. Event challenges are never touched.
     */
    protected function refreshRewards(): void
    {
        $column = $this->option('include-active') ? 'end_time' : 'start_time';

        $challenges = TimedChallenge::whereIn('type', [ChallengeType::Daily, ChallengeType::Weekly])
            ->where($column, '>', Carbon::now())
            ->orderBy('start_time')
            ->get();

        foreach ($challenges as $challenge) {
            $old = $challenge->getRewards()[0] ?? null;
            $new = TimedChallengeFactory::pickReward($challenge->type);
            $challenge->rewards = [$new];
            $challenge->save();

            $this->line(sprintf('%s %s %s: %s -> %d %s', $challenge->start_time, $challenge->type->value, $challenge->faction->value,
                $old === null ? 'none' : $old->amount.' '.$old->id, $new->amount, $new->id));
        }

        $this->info('Updated the rewards of '.$challenges->count().' challenge(s).');
    }

    protected function createIfMissing(Carbon $time, Faction $faction, ChallengeType $type, $log): void
    {
        $exists = TimedChallenge::where('type', $type)
            ->where('faction', $faction)
            ->where('slot', $time->format('Y-m-d'))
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
        } catch (UniqueConstraintViolationException) {
            // Another run (a second scheduler or a manual run) created it at the same moment.
            $log->info("{$type->value} {$faction->value} challenge for {$time} was already created by another run");
        } catch (TimedChallengeFactoryException $e) {
            $log->error($e->getMessage());
        }
    }
}
