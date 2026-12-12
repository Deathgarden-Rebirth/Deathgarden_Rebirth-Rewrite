<?php

namespace App\Http\Controllers\Api\Player;

use App\Classes\MatchBonus\GameModifierBuilder;
use App\Http\Controllers\Controller;
use App\Http\Responses\Api\Player\ModifiersMeResponse;
use Illuminate\Support\Facades\Auth;

class ModifierCenterController extends Controller
{
    /**
     * The player's own modifiers. The client reads the game modifiers from it (login, lobby, after matches).
     */
    public function modifiersMe()
    {
        $user = Auth::user();

        return json_encode(new ModifiersMeResponse($user->id, $user->id, GameModifierBuilder::activeModifiers()));
    }

    /**
     * Another player's modifiers. The host asks this for every player that joins its match.
     * Match bonuses are global, so every player gets the same list.
     */
    public function modifiersOfUser(string $userId)
    {
        return json_encode(new ModifiersMeResponse($userId, $userId, GameModifierBuilder::activeModifiers()));
    }
}
