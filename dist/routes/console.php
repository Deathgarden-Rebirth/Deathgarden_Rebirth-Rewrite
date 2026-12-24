<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune')->daily();
Schedule::command('matchmaking:process')->everyTenSeconds();
Schedule::command('matchmaking:cleanup')->everyThirtySeconds();
// Runs hourly (the command skips challenges that already exist), so a missed midnight run
// no longer leaves a day without a daily challenge after the 21:00 rollover.
Schedule::command('app:generate-timed-challenges')->hourly()->withoutOverlapping();
Schedule::command('app:cleanup-logs')->daily();
// Resets the XP/currency multipliers to 1 when the bonus end time of the Match Configuration has passed
// (also done on every read of the multipliers, so this only matters when nobody reads them)
Schedule::command('match-bonuses:expire')->everyMinute()->withoutOverlapping();
// Shared match worlds are deleted when their match ends; this removes those of matches that never ended properly
Schedule::command('world-files:prune')->hourly()->withoutOverlapping();
// Post-match chat filter inbox summaries are sent when a match is archived; this catches matches whose end was never reported
Schedule::command('chat-filter:send-summaries')->everyTenMinutes()->withoutOverlapping();
// Rewards that were not claimed by the end of an event's claim period go to the inbox
Schedule::command('game-events:settle')->everyFiveMinutes()->withoutOverlapping();
// Schedule::command('app:set-currency-modifiers')->hourlyAt(1);
