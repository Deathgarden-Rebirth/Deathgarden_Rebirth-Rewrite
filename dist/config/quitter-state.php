<?php

use Carbon\CarbonInterval;

return [
    'max-available-strikes' => 5,

    'strike-refresh-time' => CarbonInterval::hour(),

    // Honor reward: granted after every match the player finishes without quitting.
    'stay-match-reward' => [
        'currency' => 'CurrencyC', // Ink Cells
        'amount' => 100,
    ],
];
