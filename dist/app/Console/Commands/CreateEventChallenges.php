<?php

namespace App\Console\Commands;

use App\Classes\Factory\TimedChallengeFactory;
use App\Enums\Game\ChallengeType;
use App\Enums\Game\Faction;
use App\Enums\Game\RewardType;
use App\Http\Responses\Api\General\Reward;
use App\Models\Game\CatalogItem;
use App\Models\Game\TimedChallenge;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Ramsey\Uuid\Uuid;

/**
 * Creates the event challenges of an event for a given time window.
 * Event challenges are TimedChallenges of type "Event"; the client lists them in its event tab
 * and the rewards are granted when the challenge gets completed (see ChallengeController::setChallengeAsCompleted).
 */
class CreateEventChallenges extends Command
{
    protected $signature = 'app:create-event-challenges
                            {event : Key of the event in EVENTS}
                            {--start= : Start time, e.g. "2026-12-22 21:00"}
                            {--end= : End time, e.g. "2027-01-12 21:00"}
                            {--dry-run : Only show what would be created}';

    protected $description = 'Create the event challenges (with their rewards) of an event for the given time window';

    /**
     * Each entry: blueprint path => [faction, completion value, rewards].
     * Inventory rewards use the catalog item id (hex GUID), currency rewards the currency id.
     */
    const EVENTS = [
        'unmasked' => [
            // Heal 500 health on allies as Sawbones -> "Bedside Manner" (Sawbones Unmasked head)
            '/Game/Challenges/Character/Challenge_Sawbones_Heal_Runner.Challenge_Sawbones_Heal_Runner' => [
                Faction::Runner, 500, [[RewardType::Inventory, 1, '88D390DE18A8F5F33135AB4DF0425115']],
            ],
            // Shield 50 Scavengers as Inked -> "Bare Face" (Inked Unmasked head)
            '/Game/Challenges/Character/Challenge_Inked_Shield_Runner.Challenge_Inked_Shield_Runner' => [
                Faction::Runner, 50, [[RewardType::Inventory, 1, '010D80F3FAFA64A063FFAC2A50EAE429']],
            ],
            // Assist 20 Scavengers in chases with Smoke Screen as Fog -> "Clear Air" (Fog Unmasked head)
            '/Game/Challenges/Character/Challenge_Fog_SmokeAssist_Runner.Challenge_Fog_SmokeAssist_Runner' => [
                Faction::Runner, 20, [[RewardType::Inventory, 1, '5E82E718D8D3C1127FF52694D4E1A4A0']],
            ],
            // Clone 50 Scavengers as Switch -> "Unfiltered" (Switch Unmasked head)
            '/Game/Challenges/Character/Challenge_Switch_Clone_Runner.Challenge_Switch_Clone_Runner' => [
                Faction::Runner, 50, [[RewardType::Inventory, 1, 'C2259792D5929C1E26839AA20CE277BB']],
            ],
            // Hit 50 Scavengers with Active Camo as Ghost -> "Out of Hiding" (Ghost Unmasked head)
            '/Game/Challenges/Character/Challenge_Ghost_ActiveCamo_Runner.Challenge_Ghost_ActiveCamo_Runner' => [
                Faction::Runner, 50, [[RewardType::Inventory, 1, 'B09BD4A2FEA5EBBF2DAFE47C76EC927E']],
            ],
            // Speed boost 20 Scavengers as Dash. There is no Unmasked head for Dash, so this one rewards currency.
            '/Game/Challenges/Character/Challenge_Dash_SpeedBoost_Runner.Challenge_Dash_SpeedBoost_Runner' => [
                Faction::Runner, 20, [[RewardType::Currency, 5000, 'CurrencyA']],
            ],
        ],
    ];

    public function handle(): int
    {
        $eventKey = $this->argument('event');
        if (!isset(static::EVENTS[$eventKey])) {
            $this->error("Unknown event '$eventKey'. Known events: " . implode(', ', array_keys(static::EVENTS)));
            return self::FAILURE;
        }

        if (!$this->option('start') || !$this->option('end')) {
            $this->error('Both --start and --end are required.');
            return self::FAILURE;
        }

        $start = Carbon::parse($this->option('start'));
        $end = Carbon::parse($this->option('end'));
        if (!$end->isAfter($start)) {
            $this->error('--end must be after --start.');
            return self::FAILURE;
        }

        $created = 0;
        foreach (static::EVENTS[$eventKey] as $blueprint => [$faction, $completionValue, $rewards]) {
            if (!TimedChallengeFactory::isValidBlueprintPath($blueprint)) {
                $this->error("Invalid blueprint path, skipped: $blueprint");
                continue;
            }

            $exists = TimedChallenge::where('type', ChallengeType::Event)
                ->where('blueprint_path', $blueprint)
                ->where('start_time', $start)
                ->exists();
            if ($exists) {
                $this->line("Already exists, skipped: $blueprint");
                continue;
            }

            $rewardObjects = [];
            foreach ($rewards as [$type, $amount, $id]) {
                if ($type === RewardType::Inventory && CatalogItem::find(Uuid::fromString($id)->toString()) === null) {
                    $this->warn("Reward item $id is not in the catalog (import the catalog first).");
                }
                $rewardObjects[] = new Reward($type, $amount, $id);
            }

            $this->line(sprintf('%s %s %s x%d -> %s', $this->option('dry-run') ? '[dry-run]' : 'Create', $faction->value,
                $blueprint, $completionValue, json_encode($rewardObjects)));

            if ($this->option('dry-run'))
                continue;

            $challenge = new TimedChallenge();
            $challenge->type = ChallengeType::Event;
            $challenge->faction = $faction;
            $challenge->blueprint_path = $blueprint;
            $challenge->completion_value = $completionValue;
            $challenge->start_time = $start;
            $challenge->end_time = $end;
            $challenge->rewards = $rewardObjects;
            $challenge->save();
            ++$created;
        }

        $this->info("Created $created event challenge(s) for '$eventKey' ($start - $end).");
        return self::SUCCESS;
    }
}
