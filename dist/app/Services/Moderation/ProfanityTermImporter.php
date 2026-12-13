<?php

namespace App\Services\Moderation;

use App\Models\Admin\ProfanityTerm;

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

        ProfanityTerm::withoutEvents(function () use ($overwrite, $directory, &$stats) {
            foreach (ProfanityTermFiles::load($directory) as $entry) {
                if (ProfanityMatcher::validateTerm($entry['term']) !== null) {
                    $stats['invalid'][] = $entry['language'].': '.$entry['term'];

                    continue;
                }

                $term = ProfanityTerm::findEntry($entry['term'], $entry['language']);

                if ($term === null) {
                    ProfanityTerm::create($entry + ['is_active' => true, 'source' => ProfanityTerm::SOURCE_FILE]);
                    $stats['added']++;

                    continue;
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
