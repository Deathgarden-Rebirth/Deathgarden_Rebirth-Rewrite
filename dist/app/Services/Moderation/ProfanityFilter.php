<?php

namespace App\Services\Moderation;

use App\Models\Admin\ProfanityTerm;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Chat and player name filter backed by the profanity_terms table. Falls back to the bundled
 * word lists while the table is empty or unreachable. Everything runs locally.
 */
class ProfanityFilter
{
    public const VERSION_CACHE_KEY = 'profanity-filter-version';

    public const COMPILED_CACHE_KEY = 'profanity-filter-compiled-';

    // Kept per worker (Octane) and rebuilt when the version in the cache changes.
    private static ?ProfanityMatcher $matcher = null;

    private static ?string $matcherVersion = null;

    public function check(string $text): ProfanityResult
    {
        return $this->matcher()->check($text);
    }

    public function sanitizeName(string $name, ?ProfanityResult $result = null): string
    {
        return $this->matcher()->sanitizeName($name, $result);
    }

    public function matcher(): ProfanityMatcher
    {
        $version = Cache::rememberForever(self::VERSION_CACHE_KEY, fn () => (string) Str::uuid());

        if (self::$matcher !== null && self::$matcherVersion === $version) {
            return self::$matcher;
        }

        $compiled = Cache::get(self::COMPILED_CACHE_KEY.$version);

        if (! is_array($compiled)) {
            [$entries, $fromDatabase] = $this->loadEntries();
            $compiled = ProfanityMatcher::fromEntries($entries)->toCompiled();

            // Don't keep the file fallback forever when the database just wasn't reachable.
            if ($fromDatabase) {
                Cache::forever(self::COMPILED_CACHE_KEY.$version, $compiled);
            }
        }

        self::$matcher = ProfanityMatcher::fromCompiled($compiled);
        self::$matcherVersion = $version;

        return self::$matcher;
    }

    /**
     * Call after the word lists changed.
     */
    public static function flushCache(): void
    {
        $oldVersion = Cache::get(self::VERSION_CACHE_KEY);
        if (is_string($oldVersion)) {
            Cache::forget(self::COMPILED_CACHE_KEY.$oldVersion);
        }

        Cache::forever(self::VERSION_CACHE_KEY, (string) Str::uuid());
        self::$matcher = null;
        self::$matcherVersion = null;
    }

    /**
     * @return array{0: list<array{term: string, category: string|ProfanityCategory, language: string}>, 1: bool}
     */
    private function loadEntries(): array
    {
        try {
            if (Schema::hasTable('profanity_terms') && ProfanityTerm::query()->exists()) {
                $entries = ProfanityTerm::query()
                    ->where('is_active', true)
                    ->get(['term', 'category', 'language'])
                    ->map(fn (ProfanityTerm $term) => [
                        'term' => $term->term,
                        'category' => $term->category,
                        'language' => $term->language,
                    ])
                    ->all();

                return [$entries, true];
            }
        } catch (Throwable $e) {
            Log::warning('Profanity filter: could not load the word lists from the database, using the bundled files. '.$e->getMessage());

            return [ProfanityTermFiles::load(), false];
        }

        return [ProfanityTermFiles::load(), true];
    }
}
