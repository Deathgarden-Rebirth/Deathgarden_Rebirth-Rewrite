<?php

use App\Services\Moderation\ProfanityTermImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Word lists of the chat filter, filled from database/data/profanity (php artisan app:profanity-import).
     */
    public function up(): void
    {
        Schema::create('profanity_terms', function (Blueprint $table) {
            $table->id();
            $table->string('term', 191);
            $table->string('category', 16)->index();
            $table->string('language', 16)->index();
            $table->boolean('is_active')->default(true);
            $table->string('source', 16)->default('file');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['term', 'language']);
        });

        try {
            app(ProfanityTermImporter::class)->import();
        } catch (Throwable $e) {
            // The filter falls back to the bundled files, so an import failure is not fatal.
            Log::warning('Could not import the profanity word lists: '.$e->getMessage());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('profanity_terms');
    }
};
