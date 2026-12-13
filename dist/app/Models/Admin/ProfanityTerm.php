<?php

namespace App\Models\Admin;

use App\Services\Moderation\ProfanityCategory;
use App\Services\Moderation\ProfanityFilter;
use Illuminate\Database\Eloquent\Model;

/**
 * One entry of the chat filter word lists. See ProfanityMatcher for the syntax.
 */
class ProfanityTerm extends Model
{
    public const SOURCE_FILE = 'file';

    public const SOURCE_ADMIN = 'admin';

    // Every list is checked for every message: the game always sends "en" as the chat language.
    public const LANGUAGES = [
        'en' => 'English',
        'de' => 'German',
        'fr' => 'French',
        'es' => 'Spanish',
        'ru' => 'Russian',
        'zh-Hans' => 'Chinese',
        'pl' => 'Polish',
        'it' => 'Italian',
        'pt-BR' => 'Portuguese (Brazil)',
        'nl' => 'Dutch',
        'tr' => 'Turkish',
    ];

    protected $fillable = [
        'term',
        'category',
        'language',
        'is_active',
        'allow_collision',
        'source',
        'notes',
    ];

    protected $casts = [
        'category' => ProfanityCategory::class,
        'is_active' => 'bool',
        'allow_collision' => 'bool',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => ProfanityFilter::flushCache());
        static::deleted(fn () => ProfanityFilter::flushCache());
    }

    public static function findEntry(string $term, string $language): ?ProfanityTerm
    {
        return static::where('term', $term)->where('language', $language)->first();
    }
}
