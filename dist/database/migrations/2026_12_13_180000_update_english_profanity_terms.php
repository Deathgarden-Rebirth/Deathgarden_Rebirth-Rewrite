<?php

use App\Models\Admin\ProfanityTerm;
use App\Services\Moderation\ProfanityTermImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * More English entries. "slut*" is replaced by phrases ("slut" is Swedish for "end"), so the old
     * bundled entry is removed; the new entries are imported.
     */
    public function up(): void
    {
        ProfanityTerm::where('term', 'slut*')
            ->where('language', 'en')
            ->where('source', ProfanityTerm::SOURCE_FILE)
            ->delete();

        try {
            app(ProfanityTermImporter::class)->import();
        } catch (Throwable $e) {
            Log::warning('Could not import the profanity word lists: '.$e->getMessage());
        }
    }

    public function down(): void
    {
        //
    }
};
