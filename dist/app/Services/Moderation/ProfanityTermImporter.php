<?php

namespace App\Services\Moderation;

use App\Models\Admin\ProfanityTerm;
use Illuminate\Support\Facades\Schema;

/**
 * Copies the bundled word lists into the profanity_terms table.
 */
class ProfanityTermImporter
{
    /**
     * New entries are added. Existing ones are left alone (an admin may have disabled or moved them),
     * unless $overwrite is set: then file entries get their category from the file again and are re-enabled.
     *
     * @return array{added: int, updated: int, unchanged: int, invalid: list<string>}
     */
    public function import(bool $overwrite = false, ?string $directory = null): array
    {
        $stats = ['added' => 0, 'updated' => 0, 'unchanged' => 0, 'invalid' => []];
        $hasCollisionFlag = Schema::hasColumn('profanity_terms', 'allow_collision');

        ProfanityTerm::withoutEvents(function () use ($overwrite, $directory, $hasCollisionFlag, &$stats) {
            foreach (ProfanityTermFiles::load($directory) as $entry) {
                if (ProfanityMatcher::validateTerm($entry['term']) !== null) {
                    $stats['invalid'][] = $entry['language'].': '.$entry['term'];

                    continue;
                }

                $term = ProfanityTerm::findEntry($entry['term'], $entry['language']);
                $attributes = [
                    'term' => $entry['term'],
                    'category' => $entry['category'],
                    'language' => $entry['language'],
                ];
                // Older migrations import before the allow_collision column exists
                if ($hasCollisionFlag) {
                    $attributes['allow_collision'] = $entry['allow_collision'] ?? false;
                }

                if ($term === null) {
                    ProfanityTerm::create($attributes + ['is_active' => true, 'source' => ProfanityTerm::SOURCE_FILE]);
                    $stats['added']++;

                    continue;
                }

                // A collision marker added to the files is always taken over
                if ($hasCollisionFlag && $term->source === ProfanityTerm::SOURCE_FILE && $attributes['allow_collision'] && ! $term->allow_collision) {
                    $term->allow_collision = true;
                    if (! $overwrite) {
                        $term->save();
                        $stats['updated']++;

                        continue;
                    }
                }

                if ($overwrite && $term->source === ProfanityTerm::SOURCE_FILE) {
                    $term->fill(['category' => $entry['category'], 'is_active' => true]);
                    if ($term->isDirty()) {
                        $term->save();
                        $stats['updated']++;

                        continue;
                    }
                }

                $stats['unchanged']++;
            }
        });

        ProfanityFilter::flushCache();

        return $stats;
    }
}
