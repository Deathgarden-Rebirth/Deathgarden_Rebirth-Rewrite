<?php

namespace App\Services\Moderation;

/**
 * Reads the bundled word lists: database/data/profanity/{language}.{category}.txt,
 * one entry per line, "#" starts a comment.
 */
final class ProfanityTermFiles
{
    public static function defaultDirectory(): string
    {
        return database_path('data/profanity');
    }

    /**
     * @return list<array{term: string, category: string, language: string}>
     */
    public static function load(?string $directory = null): array
    {
        $directory ??= self::defaultDirectory();
        $entries = [];

        foreach (glob(rtrim($directory, '/\\').DIRECTORY_SEPARATOR.'*.txt') ?: [] as $file) {
            if (preg_match('/^(?<language>[A-Za-z]{2,3}(?:-[A-Za-z]{2,4})?)\.(?<category>[a-z]+)\.txt$/', basename($file), $name) !== 1) {
                continue;
            }

            $category = ProfanityCategory::tryFrom($name['category']);
            if ($category === null) {
                continue;
            }

            foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $line = trim(preg_replace('/#.*$/u', '', str_replace("\u{FEFF}", '', $line)) ?? '');
                if ($line === '') {
                    continue;
                }

                $entries[] = ['term' => $line, 'category' => $category->value, 'language' => $name['language']];
            }
        }

        return $entries;
    }
}
