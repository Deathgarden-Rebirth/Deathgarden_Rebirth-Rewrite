<?php

namespace App\Http\Controllers\Api\Player;

use App\Classes\Config\SpecialUnlocksItemsConfig;
use App\Enums\Auth\Permissions;
use App\Enums\Game\RewardType;
use App\Helper\Uuid\UuidHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Player\GetInventoryRequest;
use App\Http\Requests\Api\Player\ResetCharacterProgressionForPrestigeRequest;
use App\Http\Requests\Api\Player\UnlockSpecialitemsRequest;
use App\Http\Responses\Api\General\Reward;
use App\Http\Responses\Api\Player\GetBanStatusResponse;
use App\Http\Responses\Api\Player\GetQuitterStateResponse;
use App\Http\Responses\Api\Player\ResetCharacterProgressionForPrestigeResponse;
use App\Models\Game\CatalogItem;
use App\Models\Game\CharacterData;
use App\Models\Game\PrestigeReward;
use App\Models\Game\QuitterState;
use App\Models\User\PlayerData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

class PlayerController extends Controller
{
    /** The last successful prestige of a character, for a game that did not get the answer in time */
    const PRESTIGE_REPLY = 'prestige_reply_';
    const PRESTIGE_REPLY_SECONDS = 180;

    /** The same as MaxAllowedPrestigeLevel in the game's configuration */
    const MAX_PRESTIGE_LEVEL = 8;

    public function getBanStatus()
    {
        $user = Auth::user();

        $banCheckQuery = $user->bans()
            ->where('start_date', '<', Carbon::now()->toDateTimeString())
            ->where('end_date', '>', Carbon::now()->toDateTimeString());

        if (!$banCheckQuery->exists())
            return json_encode(new GetBanStatusResponse(false));

        return json_encode(new GetBanStatusResponse(true, $banCheckQuery->first()));
    }

    public function getInventory(GetInventoryRequest $request)
    {
        $user = Auth::user();
        $playerData = $user->playerData();

        // every level of the power chains must be owned before the client reads the inventory, or the menu shows level 1
        CharacterData::grantPowerLevels($playerData);
        CharacterData::grantBasicEmblems($playerData);
        if ($user->staffRole() !== null)
            CharacterData::grantStaffEmblems($playerData);
        CharacterData::grantDeadfallHair($playerData);

        $inventoryItems = $playerData->inventory;
        $inventoryData = [];

        foreach ($inventoryItems as $item) {
            $inventoryData[] = [
                'quantity' => 1,
                'objectId' => Uuid::fromString($item->id)->getHex()->toString(),
                'lastUpdateAt' => $item->pivot->updated_at->getTimestamp(),
            ];
        }

        $response = [
            'code' => 200,
            'message' => 'OK',
            'data' => [
                'playerId' => $user->id,
                'inventory' => $inventoryData,
            ],
        ];

        return json_encode($response);
    }

    public function unlockSpecialItems(UnlockSpecialitemsRequest $request)
    {
        $playerData = Auth::user()->playerData();

        $itemsToCheck = [];

        foreach ($request->appIds as $appid) {
            $itemsToCheck = [...$itemsToCheck, ...SpecialUnlocksItemsConfig::getFromAppId($appid)];
        }

        // Deathgarden 1 players also get their items without any other game or DLC
        if($playerData->has_played_dg_1)
            $itemsToCheck = [...$itemsToCheck, ...SpecialUnlocksItemsConfig::LEGACY, ...SpecialUnlocksItemsConfig::BETA];

        if(count($itemsToCheck) === 0)
            return ['unlockedItems' => []];

        $itemsToCheck = UuidHelper::convertFromHexToUuidCollecton($itemsToCheck, true)->unique();
        $itemsToAdd = $itemsToCheck->diff($playerData->inventory()->allRelatedIds());

        // An id that is not in the catalog table would fail on the foreign key and none of the items would be added
        $itemsToAdd = CatalogItem::whereIn('id', $itemsToAdd)->pluck('id');

        if($itemsToAdd->isEmpty())
            return ['unlockedItems' => []];

        $playerData->inventory()->syncWithoutDetaching($itemsToAdd);

        return json_encode(['unlockedItems' => UuidHelper::convertFromUuidToHexCollection($itemsToAdd)]);
    }

    public function getQuitterState()
    {
        $quitterState = Auth::user()->playerData()->quitterState;

        $quitterState->checkStrikeRefresh();

        $response = new GetQuitterStateResponse(
            $quitterState->strike_refresh_time === null ? 0 : Carbon::parse($quitterState->strike_refresh_time)->getTimestamp(),
            $quitterState->strikes_left,
            $quitterState->stay_match_streak,
            $quitterState->stay_match_streak_previous,
            $quitterState->has_quit_once,
            $quitterState->quit_match_streak,
            $quitterState->quit_match_streak_previous,
        );

        $response->stayMatchStreakRewards = QuitterState::getReward($quitterState->stay_match_streak);

        return json_encode($response);
    }

    public function resetCharacterProgressionForPrestige(ResetCharacterProgressionForPrestigeRequest $request)
    {
        $playerDataId = Auth::user()->playerData()->id;
        $characterCatalogItem = CatalogItem::find(Uuid::fromString($request->characterCatalogId)->toString());

        // All or nothing: a player must never lose the perks without getting the prestige level for them.
        // The lock on the player also lets a second request wait until the first one is done.
        return DB::transaction(function () use ($request, $playerDataId, $characterCatalogItem) {
            $playerData = PlayerData::lockForUpdate()->findOrFail($playerDataId);
            $characterData = $playerData->characterDataForCharacter($request->character);
            $replyKey = static::PRESTIGE_REPLY . $characterData->id;

            if(!$this->checkPrestigePrerequisites($playerData, $characterData, $characterCatalogItem)) {
                // The game gives up on a request after 20 seconds and then lets the player try again.
                // If the first attempt went through, it gets that answer again instead of a refusal.
                $lastReply = Cache::get($replyKey);
                if($lastReply !== null && $lastReply['level'] === $characterData->prestige_level)
                    return $lastReply['json'];

                return json_encode(ResetCharacterProgressionForPrestigeResponse::createAbortResponse($characterData->prestige_level));
            }

            $this->resetCharacter($playerData, $characterData);

            /** @var PrestigeReward $prestigeReward */
            $prestigeReward = $characterCatalogItem->prestigeRewards[$characterData->prestige_level];

            $playerData->currency_a -= $prestigeReward->cost_currency_a;
            $playerData->currency_b -= $prestigeReward->cost_currency_b;
            $playerData->currency_c -= $prestigeReward->cost_currency_c;

            $rewardIdsToAdd = [];
            $responseRewards = [];

            foreach ($prestigeReward->rewardItems as $rewardItem) {
                if($rewardItem->currency !== null) {
                    // CurrencyA, CurrencyB or CurrencyC, the names the game uses too
                    $playerData->{Str::snake($rewardItem->currency)} += $rewardItem->amount;
                    $responseRewards[] = new Reward(RewardType::Currency, $rewardItem->amount, $rewardItem->currency);
                    continue;
                }

                $rewardIdsToAdd[] = $rewardItem->catalog_item_id;
                $responseRewards[] = new Reward(
                    RewardType::Inventory,
                    1,
                    $rewardItem->catalog_item_id,
                );
            }

            $this->addMissingItems($playerData, $rewardIdsToAdd);

            ++$characterData->prestige_level;

            $playerData->save();
            $characterData->save();

            $response = new ResetCharacterProgressionForPrestigeResponse();
            $response->prestigelevel = $characterData->prestige_level;
            $response->rewards = $responseRewards;

            $json = json_encode($response);
            $reply = ['level' => $characterData->prestige_level, 'json' => $json];
            DB::afterCommit(fn () => Cache::put($replyKey, $reply, static::PRESTIGE_REPLY_SECONDS));

            return $json;
        });
    }

    /**
     * Adds the items the player does not own yet with a single insert (syncWithoutDetaching needs one per item).
     *
     * @param string[] $itemIds
     */
    protected function addMissingItems(PlayerData $playerData, array $itemIds): void
    {
        $inventory = $playerData->inventory();
        $now = now();

        $inventory->newPivotStatement()->insertOrIgnore(array_map(fn ($itemId) => [
            $inventory->getForeignPivotKeyName() => $playerData->id,
            $inventory->getRelatedPivotKeyName() => (string) $itemId,
            'created_at' => $now,
            'updated_at' => $now,
        ], array_values($itemIds)));
    }

    protected function resetCharacter(PlayerData $playerData, CharacterData $characterData): void
    {
        $config = $characterData->character->getCharacter()->getItemConfigClass();
        $allItemsToRemove = CatalogItem::find(UuidHelper::convertFromHexToUuidCollecton($config::getAllItems(), true));
        $defaultItems = UuidHelper::convertFromHexToUuidCollecton([
            ...$config::getDefaultEquipment(),
            ...$config::getDefaultEquippedPerks(),
            ...$config::getDefaultPowers(),
            ...$config::getDefaultEquippedWeapons(),
            ...$config::getDefaultWeapons(),
            ...$config::getDefaultEquippedBonuses(),
            ...$config::getDefaultCustomizations(),
        ], true);

        // first detach all character items
        $playerData->inventory()->detach($allItemsToRemove);
        //then attach the defaults again
        $this->addMissingItems($playerData, [...$defaultItems, $config::getCharacterId()->toString()]);

        // Remove signature challenges, in one go: this used to be two queries per item
        $challengeIds = $allItemsToRemove->load('requiredChallenges')
            ->flatMap(fn (CatalogItem $item) => $item->requiredChallenges->modelKeys())
            ->unique();
        if($challengeIds->isNotEmpty())
            $playerData->challenges()->detach($challengeIds->all());

        // Remove all picked Challenges
        $characterData->pickedChallenges()->delete();

        // reset experience and level
        $characterData->experience = 0;
        $characterData->level = 1;
    }

    /**
     * Checks if the player has the required items in his inventory (Lv. 10) and if he has enough currency
     *
     * @param PlayerData $playerData
     * @param CharacterData $characterData
     * @param CatalogItem $characterItem
     * @return bool Whether the player is allowed to prestige the character or not
     */
    protected function checkPrestigePrerequisites(PlayerData $playerData, CharacterData $characterData, CatalogItem $characterItem): bool
    {
        $log = Log::channel('prestige_debug');
        $log->info("Checking Requirements for {$playerData->user_id}");

        // The catalog says how many levels a character has
        if($characterData->prestige_level >= min(static::MAX_PRESTIGE_LEVEL, $characterItem->prestigeRewards->count())) {
            $log->warning('Prestige forbidden, already at max prestige');
            return false;
        }

        $config = $characterData->character->getCharacter()->getItemConfigClass();
        $allCharacterItems = CatalogItem::find(UuidHelper::convertFromHexToUuidCollecton($config::getAllItems(), true));

        // Because prestige should only be possible if you have all lvl 10 items for the character,
        // we check if all of these level 10 items are in our inventory.
        /** @var CatalogItem[]|Collection $itemsToCheck */
        $itemsToCheck = $allCharacterItems->filter(function (CatalogItem $item) {
            return Str::contains($item->display_name, '_010_');
        });

        $missingItem = false;
        $ownedItems = $playerData->inventory()->whereKey($itemsToCheck->modelKeys())->pluck('catalog_items.id')->flip();

        foreach ($itemsToCheck as $item) {
            if (!$ownedItems->has($item->id)) {
                $log->warning("User still needs to unlock item $item->display_name");
                $missingItem = true;
            }
        }

        if($missingItem)
            return false;

        $prestigeReward = $characterItem->prestigeRewards[$characterData->prestige_level];
        // Check if we can afford the prestige, if not return false;
        if( $playerData->currency_a < $prestigeReward->cost_currency_a ||
            $playerData->currency_b < $prestigeReward->cost_currency_b ||
            $playerData->currency_c < $prestigeReward->cost_currency_c)
        {
            $log->warning("user doesn't have enough currency");
            return false;
        }

        return true;
    }
}
