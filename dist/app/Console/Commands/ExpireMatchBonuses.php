<?php

namespace App\Console\Commands;

use App\Models\Admin\MatchBonusSchedule;
use Illuminate\Console\Command;

class ExpireMatchBonuses extends Command
{
    protected $signature = 'match-bonuses:expire';

    protected $description = 'Resets the XP and currency multipliers to 1 once the bonus end time from the Match Configuration has passed';

    public function handle(): int
    {
        if (MatchBonusSchedule::expireIfDue())
            $this->info('Match bonus ended: multipliers reset to 1.');

        return self::SUCCESS;
    }
}
