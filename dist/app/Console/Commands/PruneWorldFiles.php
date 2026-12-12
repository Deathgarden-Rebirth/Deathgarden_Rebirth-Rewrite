<?php

namespace App\Console\Commands;

use App\Classes\Matchmaking\WorldFileStore;
use Illuminate\Console\Command;

class PruneWorldFiles extends Command
{
    protected $signature = 'world-files:prune {--hours=6 : Delete the worlds of matches uploaded longer ago than this}';

    protected $description = 'Deletes shared match worlds that were not removed at the end of their match (crashed or abandoned matches)';

    public function handle(): int
    {
        $deleted = WorldFileStore::prune(max(1, (int) $this->option('hours')));
        $this->info("Deleted the worlds of {$deleted} matches.");

        return self::SUCCESS;
    }
}
