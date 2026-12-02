<?php

namespace App\Http\Controllers\Api\Og;

use App\Http\Controllers\Controller;
use App\Models\Game\CatalogItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;

/**
 * Wallet and purchases for the original Deathgarden client.
 *
 * OG has a single currency id, PROGRESSION_CURRENCY (stored in player_data.currency_a), and sends
 * purchases without "currencyGroup": item = {objectId, oldQuantity, wantedQuantity, currencyType},
 * set = {itemId, currencyId}. Response shapes follow the Bloodharvest ones with the OG currency id;
 * they are not verified against the OG client yet (every request is logged on the OG deployment).
 */
class OgShopController extends Controller
{
    public function getCurrencies()
    {
        $playerData = Auth::user()->playerData();

        return response()->json([
            'list' => [static::walletEntry($playerData->currency_a)],
        ]);
    }

    public function purchaseItem(Request $request)
    {
        $data = $request->validate([
            'data.objectId' => 'required|string',
            'data.oldQuantity' => 'required|integer',
            'data.wantedQuantity' => 'required|integer|gte:data.oldQuantity',
            'data.currencyType' => 'nullable|string',
        ])['data'];

        $user = Auth::user();
        $playerData = $user->playerData();
        $item = CatalogItem::find(Uuid::fromString($data['objectId'])->toString());

        if ($item === null || !$item->purchasable)
            return response('Item not found or not purchasable.', 404);

        $quantity = $data['wantedQuantity'] - $data['oldQuantity'];
        $cost = ($item->default_cost_currency_a ?? 0) * $quantity;

        if ($playerData->currency_a < $cost)
            return response('Not enough Currency', 418);

        try {
            $playerData->inventory()->syncWithoutDetaching([$item->id]);
        } catch (UniqueConstraintViolationException) {
            return response('Item already in inventory.', 418);
        }

        $playerData->currency_a -= $cost;
        $playerData->save();

        $hexId = Uuid::fromString($item->id)->getHex()->toString();
        Log::channel('og_requests')->info("Purchase $hexId by $user->id for $cost ".config('game.og.currency_id'));

        return response()->json([
            'playerId' => $user->id,
            'objectId' => $hexId,
            'quantity' => $quantity,
            'walletEntry' => [static::walletEntry($playerData->currency_a, $cost)],
            'rewardItems' => [$hexId],
        ]);
    }

    public function purchaseSet(Request $request)
    {
        $data = $request->validate([
            'data.itemId' => 'required|string',
            'data.currencyId' => 'nullable|string',
        ])['data'];

        $playerData = Auth::user()->playerData();
        $setItem = CatalogItem::find(Uuid::fromString($data['itemId'])->toString());

        if ($setItem === null)
            return response('Set item not found.', 404);

        $bundleItems = $setItem->bundleItems()->get(['id', 'default_cost_currency_a']);
        $cost = (int) $bundleItems->sum('default_cost_currency_a');

        if ($playerData->currency_a < $cost)
            return response('Not enough Currency', 402);

        $ids = $bundleItems->pluck('id')->push($setItem->id);
        $playerData->inventory()->syncWithoutDetaching($ids->all());
        $playerData->currency_a -= $cost;
        $playerData->save();

        $hexIds = $ids->map(fn (string $id) => Uuid::fromString($id)->getHex()->toString())->values();

        return response()->json([
            'cost' => [static::walletEntry($cost)],
            'newBalance' => [static::walletEntry($playerData->currency_a, $cost)],
            'purchasedItems' => [Uuid::fromString($setItem->id)->getHex()->toString()],
            'rewardItems' => $hexIds->all(),
        ]);
    }

    protected static function walletEntry(int $balance, ?int $debited = null): array
    {
        $entry = [
            'balance' => $balance,
            'currency' => config('game.og.currency_id'),
        ];

        if ($debited !== null)
            $entry['debited'] = $debited;

        return $entry;
    }
}
