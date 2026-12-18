<?php

namespace App\Console\Commands;

use App\Enums\Game\ChallengeType;
use App\Enums\Game\Faction;
use App\Enums\Game\RewardType;
use App\Http\Responses\Api\General\Reward;
use App\Models\Game\TimedChallenge;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Creates an example event challenge with a currency reward.
 *
 * Event challenges are TimedChallenges of type "Event". The client requests them with its own
 * Event challenge source and lists them in the EVENT CHALLENGES tab of the lobby challenge panel.
 * The reward is granted once, when the game reports the challenge as completed
 * (see ChallengeController::setChallengeAsCompleted).
 *
 * Examples:
 *   php artisan app:create-example-event-challenge
 *   php artisan app:create-example-event-challenge --faction=Hunter --currency=CurrencyA --amount=5000 --days=3
 *   php artisan app:create-example-event-challenge \
 *       --blueprint=/Game/Challenges/Challenge_Down_Hunter.Challenge_Down_Hunter --value=25 --faction=Hunter
 */
class CreateExampleEventChallenge extends Command
{
    protected $signature = 'app:create-example-event-challenge
                            {--faction=Both : Runner, Hunter or Both (one challenge per faction)}
                            {--blueprint=/Game/Challenges/Challenge_JustPlay.Challenge_JustPlay : Challenge blueprint path}
                            {--value=3 : Completion value (e.g. number of matches for JustPlay)}
                            {--currency=CurrencyC : CurrencyA (Iron), CurrencyB (Blood Cells) or CurrencyC (Ink Cells)}
                            {--amount=2500 : Currency amount granted on completion}
                            {--start= : Start time, e.g. "2026-12-20 21:00" (default: now)}
                            {--end= : End time (default: start + --days)}
                            {--days=7 : Duration in days when --end is not given}
                            {--dry-run : Only show what would be created}';

    protected $description = 'Create an example event challenge with a currency reward';

    const CURRENCIES = [
        'CurrencyA' => 'Iron',
        'CurrencyB' => 'Blood Cells',
        'CurrencyC' => 'Ink Cells',
    ];

    /**
     * The client loads "challengeBlueprint" as an object path and drops the challenge silently if it can't be
     * loaded. Valid form: /Game/Some/Folder/AssetName.AssetName
     */
    protected static function isValidBlueprintPath(string $path): bool
    {
        if (!preg_match('#^/Game(?:/[A-Za-z0-9_]+)+\.([A-Za-z0-9_]+)$#', $path, $matches))
            return false;

        $packageName = substr($path, strrpos($path, '/') + 1, strrpos($path, '.') - strrpos($path, '/') - 1);

        return $packageName === $matches[1];
    }

    public function handle(): int
    {
        $blueprint = (string)$this->option('blueprint');
        if (!static::isValidBlueprintPath($blueprint)) {
            $this->error("Invalid blueprint path: $blueprint (expected /Game/Folder/Asset.Asset)");
            return self::FAILURE;
        }

        $currency = (string)$this->option('currency');
        if (!array_key_exists($currency, static::CURRENCIES)) {
            $this->error("Unknown currency '$currency'. Use " . implode(', ', array_keys(static::CURRENCIES)) . '.');
            return self::FAILURE;
        }

        $amount = (int)$this->option('amount');
        $value = (int)$this->option('value');
        if ($amount <= 0 || $value <= 0) {
            $this->error('--amount and --value must be greater than 0.');
            return self::FAILURE;
        }

        $factions = match (strtolower((string)$this->option('faction'))) {
            'runner' => [Faction::Runner],
            'hunter' => [Faction::Hunter],
            'both' => [Faction::Runner, Faction::Hunter],
            default => null,
        };
        if ($factions === null) {
            $this->error('--faction must be Runner, Hunter or Both.');
            return self::FAILURE;
        }

        $start = $this->option('start') ? Carbon::parse($this->option('start')) : Carbon::now();
        $end = $this->option('end')
            ? Carbon::parse($this->option('end'))
            : $start->copy()->addDays(max(1, (int)$this->option('days')));
        if (!$end->isAfter($start)) {
            $this->error('The end time must be after the start time.');
            return self::FAILURE;
        }

        $reward = new Reward(RewardType::Currency, $amount, $currency);
        $created = 0;

        foreach ($factions as $faction) {
            $exists = TimedChallenge::where('type', ChallengeType::Event)
                ->where('faction', $faction)
                ->where('blueprint_path', $blueprint)
                ->where('start_time', $start)
                ->exists();
            if ($exists) {
                $this->line("Already exists, skipped: {$faction->value} $blueprint");
                continue;
            }

            $this->line(sprintf('%s %s event challenge: %s x%d -> %d %s, %s - %s',
                $this->option('dry-run') ? '[dry-run]' : 'Create',
                $faction->value, $blueprint, $value, $amount, static::CURRENCIES[$currency],
                $start->toDateTimeString(), $end->toDateTimeString()));

            if ($this->option('dry-run'))
                continue;

            $challenge = new TimedChallenge();
            $challenge->type = ChallengeType::Event;
            $challenge->faction = $faction;
            $challenge->blueprint_path = $blueprint;
            $challenge->completion_value = $value;
            $challenge->start_time = $start;
            $challenge->end_time = $end;
            $challenge->rewards = [$reward];
            $challenge->save();
            ++$created;
        }

        $this->info("Created $created event challenge(s).");
        return self::SUCCESS;
    }
}
