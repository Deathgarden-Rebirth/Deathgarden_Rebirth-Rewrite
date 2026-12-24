<?php

namespace App\Enums\Game;

/**
 * Who can see an event. Start and end are not part of the status, they follow from the dates (GameEvent::phase()).
 */
enum GameEventStatus: string
{
    // Only on the admin page
    case Draft = 'draft';

    // Runs for playtesters and admins, whatever the start date says
    case Playtest = 'playtest';

    // For everybody from the start date on
    case Released = 'released';
}
