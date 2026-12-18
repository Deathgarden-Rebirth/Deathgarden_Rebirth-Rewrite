<?php

namespace App\Console\Commands;

use App\Services\Moderation\ProfanityTermImporter;
use Illuminate\Console\Command;

class ImportProfanityTerms extends Command
{
    protected $signature = 'app:profanity-import {--overwrite : Reset the category of file entries and re-enable them}';

    protected $description = 'Import the bundled chat filter word lists (database/data/profanity) into the profanity_terms table';

    public function handle(ProfanityTermImporter $importer): int
    {
        $stats = $importer->import((bool) $this->option('overwrite'));

        $this->info("Added {$stats['added']}, updated {$stats['updated']}, unchanged {$stats['unchanged']}.");

        foreach ($stats['invalid'] as $invalid) {
            $this->warn("Skipped invalid entry: {$invalid}");
        }

        return self::SUCCESS;
    }
}
