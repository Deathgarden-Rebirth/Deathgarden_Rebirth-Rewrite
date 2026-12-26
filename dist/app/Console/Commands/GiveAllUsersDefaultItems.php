<?php

namespace App\Console\Commands;

use App\Classes\Character\CharacterItemConfig;
use App\Classes\Character\RunnerItemConfig\DeadfallHair;
use App\Enums\Game\Characters;
use App\Helper\Uuid\UuidHelper;
use App\Models\Game\CatalogItem;
use App\Models\User\PlayerData;
use App\Models\User\User;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GiveAllUsersDefaultItems extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:give-all-users-default-items {userId? : User id or Steam id, leave out for all players}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Unlocks everything players own by default (perks, powers, weapons, outfits, basic emblems, Deadfall hair). Only adds missing items, can be run again';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        // Items that are not in the catalog table can't be added (foreign key), so they are left out and listed
        $defaults = UuidHelper::convertFromHexToUuidCollecton(static::defaultItems(), true);
        $available = CatalogItem::whereIn('id', $defaults)->pluck('id')->map(fn ($id) => strtolower((string)$id));
        $notInCatalog = $defaults->diff($available);

        if ($notInCatalog->isNotEmpty()) {
            $this->warn($notInCatalog->count() . ' default items are not in the catalog table and are skipped (run app:import-catalog first):');
            foreach (UuidHelper::convertFromUuidToHexCollection($notInCatalog) as $hexId)
                $this->line('  ' . $hexId);
        }

        $userId = $this->argument('userId');
        if ($userId !== null) {
            $user = Str::contains($userId, '-') ? User::find($userId) : (ctype_digit($userId) ? User::findBySteamID((int)$userId) : null);
            if ($user === null) {
                $this->error('User "' . $userId . '" not found');
                return self::FAILURE;
            }
            $query = PlayerData::whereKey($user->playerData()->getKey());
        }
        else
            $query = PlayerData::query();

        $players = $changed = $added = $failed = 0;
        $query->chunkById(200, function (Collection $chunk) use ($available, &$players, &$changed, &$added, &$failed) {
            foreach ($chunk as $playerData) {
                $players++;
                $count = $this->addMissingItems($playerData, $available);
                if ($count === null)
                    $failed++;
                elseif ($count > 0) {
                    $changed++;
                    $added += $count;
                    $this->line('User ' . $playerData->user_id . ': ' . $count . ' items added');
                }
            }
        });

        $this->info($players . ' players checked, ' . $changed . ' got new items (' . $added . ' items in total)');
        if ($failed > 0)
            $this->error($failed . ' players failed, see the messages above');

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return string[] hex ids of everything a player owns by default, for all characters
     */
    public static function defaultItems(): array
    {
        $itemIds = DeadfallHair::all();

        foreach (Characters::cases() as $character) {
            /** @var class-string<CharacterItemConfig> $config */
            $config = $character->getCharacter()->getItemConfigClass();
            $itemIds = [
                ...$itemIds,
                ...$config::getDefaultEquippedBonuses(),
                ...$config::getDefaultEquippedWeapons(),
                ...$config::getDefaultEquipment(),
                ...$config::getDefaultPowers(),
                ...$config::getDefaultWeapons(),
                ...$config::getDefaultEquippedPerks(),
                ...$config::getDefaultCustomizations(),
            ];
        }

        return array_values(array_unique(array_map('strtoupper', $itemIds)));
    }

    /**
     * @param PlayerData $playerData
     * @param Collection<int, string> $itemIds uuids
     * @return int|null number of added items, null if it failed
     */
    private function addMissingItems(PlayerData $playerData, Collection $itemIds): ?int
    {
        try {
            $owned = $playerData->inventory()->allRelatedIds()->map(fn ($id) => strtolower((string)$id));
            $missing = $itemIds->diff($owned)->values();
            if ($missing->isNotEmpty())
                $playerData->inventory()->syncWithoutDetaching($missing->all());

            return $missing->count();
        } catch (QueryException $e) {
            Log::channel('single')->error($e->getMessage());
            $this->error('User ' . $playerData->user_id . ': ' . $e->getMessage());

            return null;
        }
    }
}
