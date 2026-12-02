<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune')->daily();
Schedule::command('matchmaking:process')->everyTenSeconds();
Schedule::command('matchmaking:cleanup')->everyThirtySeconds();
// Runs hourly (the command skips challenges that already exist), so a missed midnight run
// no longer leaves a day without a daily challenge after the 21:00 rollover.
Schedule::command('app:generate-timed-challenges')->hourly()->withoutOverlapping();
Schedule::command('app:cleanup-logs')->daily();
// Schedule::command('app:set-currency-modifiers')->hourlyAt(1);
