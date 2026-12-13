<?php

namespace Database\Seeders;

use App\Services\Moderation\ProfanityTermImporter;
use Illuminate\Database\Seeder;

class ProfanityTermSeeder extends Seeder
{
    public function run(ProfanityTermImporter $importer): void
    {
        $importer->import();
    }
}
