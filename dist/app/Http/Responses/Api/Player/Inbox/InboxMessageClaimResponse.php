<?php

namespace App\Http\Responses\Api\Player\Inbox;

use JsonSerializable;

class InboxMessageClaimResponse implements JsonSerializable
{
    /** @var InboxMessageClaimedReward[] array  */
    public array $inventories = [];

    /** @var InboxMessageClaimedReward[] array  */
    public array $currencies = [];

    /**
     * The game reads the claimed rewards from the top level of the response (exe: the messages/claim parser reads
     * root -> "inventories" / "currencies" -> id, newAmount, receivedAmount) and adds them to the inventory and wallet
     * right away. They used to be only under "claimed", so the items showed up after a restart or a match.
     * "claimed" stays for older tools.
     */
    public function jsonSerialize(): array
    {
        return [
            'inventories' => $this->inventories,
            'currencies' => $this->currencies,
            'claimed' => [
                'inventories' => $this->inventories,
                'currencies' => $this->currencies,
            ]
        ];
    }
}