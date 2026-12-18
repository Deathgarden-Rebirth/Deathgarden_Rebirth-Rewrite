<?php

namespace App\Services\Moderation;

/**
 * Finds the common words and sample sentences of any language a filter entry would block,
 * using the same matching as the chat filter (so stems, leetspeak and Chinese substrings count too).
 */
final class ProfanityCollisionChecker
{
    /**
     * @param  list<array<string, mixed>>  $allowed  Compiled allowlist entries (ProfanityMatcher::toCompiled()['allowed']).
     */
    public function __construct(
        private readonly CommonWordCorpus $corpus,
        private readonly array $allowed = [],
    ) {}

    public function check(string $term, ProfanityCategory $category, string $language): ProfanityCollision
    {
        // Only blocking entries can break normal chat
        if (! $category->blocks()) {
            return new ProfanityCollision();
        }

        $compiled = ProfanityMatcher::compileTerm($term, $category, $language);
        if ($compiled === null) {
            return new ProfanityCollision();
        }

        $matcher = ProfanityMatcher::fromCompiled(['terms' => [$compiled], 'allowed' => $this->allowed]);
        $cores = array_unique(array_map(fn (string $core) => str_replace(' ', '', $core), $compiled['core']));

        $words = $sentences = [];
        foreach ($this->corpus->entries as $entry) {
            $candidate = false;
            foreach ($cores as $core) {
                if ($core !== '' && str_contains($entry['forms'], $core)) {
                    $candidate = true;
                    break;
                }
            }

            if (! $candidate || ! $matcher->check($entry['text'])->blocked()) {
                continue;
            }

            $hit = ['text' => $entry['text'], 'language' => $entry['language']];
            if ($entry['kind'] === CommonWordCorpus::KIND_WORD) {
                $words[] = $hit;
            } else {
                $sentences[] = $hit;
            }
        }

        return new ProfanityCollision($words, $sentences);
    }
}
