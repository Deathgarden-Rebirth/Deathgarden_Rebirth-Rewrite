<?php

use App\Models\Admin\ProfanityTerm;
use App\Services\Moderation\ProfanityTermImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * allow_collision: the entry is a genuine slur/insult even though it is also a common word somewhere,
     * so the Profanity Terms page doesn't warn about it. Also replaces bundled entries that blocked
     * common words ("retard*" hit the French "retard", "va mourir"/"va crever" hit "il va mourir").
     */
    public function up(): void
    {
        Schema::table('profanity_terms', function (Blueprint $table) {
            $table->boolean('allow_collision')->default(false)->after('is_active');
        });

        ProfanityTerm::where('source', ProfanityTerm::SOURCE_FILE)
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('language', 'en')->where('term', 'retard*'))
                ->orWhere(fn ($query) => $query->where('language', 'fr')->whereIn('term', ['va mourir', 'va crever'])))
            ->delete();

        try {
            app(ProfanityTermImporter::class)->import();
        } catch (Throwable $e) {
            Log::warning('Could not import the profanity word lists: '.$e->getMessage());
        }
    }

    public function down(): void
    {
        Schema::table('profanity_terms', function (Blueprint $table) {
            $table->dropColumn('allow_collision');
        });
    }
};
