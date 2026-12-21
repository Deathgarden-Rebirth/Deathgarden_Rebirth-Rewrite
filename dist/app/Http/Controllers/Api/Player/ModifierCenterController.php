<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Http\Responses\Api\Player\ModifiersMeResponse;
use App\Models\Admin\CurrencyMultipliers;
use App\Models\Admin\ExperienceMultipliers;
use App\Models\Admin\MatchBonusSchedule;
use App\Models\Admin\MatchmakingSettings;
use Illuminate\Support\Facades\Auth;

class ModifierCenterController extends Controller
{
    /**
     * Not jet entirely shure what the game wants.
     *
     * @return false|string
     */
    public function modifiersMe(?string $userId = null)
    {
        $experience = ExperienceMultipliers::get();
        $currency = CurrencyMultipliers::get();
        $event = MatchBonusSchedule::get();

        if(!$experience->anyModifierActive() && !$currency->anyMultiplierActive()) {
            return json_encode(['modifiers' => []]);
        }

        return json_encode(new ModifiersMeResponse(
            $experience,
            $currency,
            $event,
        ));
    }
}
