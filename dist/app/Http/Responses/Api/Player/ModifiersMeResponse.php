<?php

namespace App\Http\Responses\Api\Player;

class ModifiersMeResponse
{
    public string $TokenId;

    public string $UserId;

    public array $RoleIds = [
        '755D4DFE-40DA1512-B01E3D8C-FF3C8D4D',
        'C50FFFBF-46866131-82F45890-651797CE',
    ];

    /**
     * Game modifiers (see GameModifierBuilder). The client reads root.modifiers; the same list is also sent
     * at the top level in case the HTTP layer already wraps the body in "root".
     */
    public array $modifiers;

    public array $root;

    public function __construct(string $userId, string $token, array $modifiers = [])
    {
        $this->TokenId = $token;
        $this->UserId = $userId;
        $this->modifiers = $modifiers;
        $this->root = ['modifiers' => $modifiers];
    }
}
