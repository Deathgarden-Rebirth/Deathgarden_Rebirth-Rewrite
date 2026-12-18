<?php

namespace App\Http\Responses\Api\Player\Purchase;

class PurchaseItemResponse
{
    /**
     * The new balance of the debited currencies. The game reads it under "wallet" (exe: purchase/item response parser
     * reads playerId, objectId, quantity, rewardItems, wallet) and updates the wallet right away, so the store's
     * "enough funds" state is computed with the new balance. "walletEntry" stays for older tools.
     */
    public WalletEntry $wallet;

    public function __construct(
        public string $playerId,
        public string $objectId,
        public int $quantity,
        public WalletEntry $walletEntry,
        public array $rewardItems = [],
    )
    {
        $this->wallet = $walletEntry;
    }
}
