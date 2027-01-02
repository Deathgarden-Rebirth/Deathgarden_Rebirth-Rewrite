<?php

namespace App\Classes\Character\RunnerItemConfig;

use App\Classes\Character\HunterItemConfig\HunterEmblems;

/**
 * Skandi (8th Scavenger, RunnerGroupH).
 * Her own kit is not decided yet: perks, powers and bonuses are Deadfall's. Override the lists here when she gets hers,
 * and RN_Character_Skandi in the game files with them.
 */
class SkandiItemConfig extends RunnerCharacterItemConfig
{
    protected static string $characterId = '5C03546E9C6857FF83A584ECC6A89ED4';

    // RN_SKANDI_*_DEFT_Item: head, upper body, lower body, vambrace (they show a placeholder outfit until hers is done)
    // + No Emblem
    protected static array $defaultEquipment = [
        '82656C83D6075DE9BAF7D2878C2EE04F',
        'B4921BB2A6F65C40907C195D2FAF174A',
        'BDB046F65DCF5330AB03B960F3CF1511',
        '7BDA09C9139C5CCBA5FFF8EAADE1796B',
        HunterEmblems::DEFAULT_EMBLEM,
    ];
}
