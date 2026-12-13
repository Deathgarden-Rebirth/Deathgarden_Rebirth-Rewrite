<?php

namespace App\Services\Moderation;

/**
 * Matches text against compiled word list entries.
 *
 * Entry syntax: "word" matches the whole word, "word*" words starting with it, "*word" words ending with it,
 * "*word*" any word containing it. Entries with spaces are phrases. Chinese/Japanese/Korean entries match anywhere.
 * Entries of the "allow" category are exceptions: a match that lies completely inside an allowed match is ignored.
 */
final class ProfanityMatcher
{
    public const FALLBACK_NAME = 'Player';

    /**
     * @param  list<array<string, mixed>>  $terms  Compiled block/report entries.
     * @param  list<array<string, mixed>>  $allowed  Compiled allowlist entries.
     */
    private function __construct(
        private readonly array $terms,
        private readonly array $allowed,
    ) {}

    /**
     * @param  iterable<array{term: string, category: string|ProfanityCategory, language: string}>  $entries
     */
    public static function fromEntries(iterable $entries): self
    {
        $terms = $allowed = [];

        foreach ($entries as $entry) {
            $category = $entry['category'] instanceof ProfanityCategory ? $entry['category'] : ProfanityCategory::tryFrom($entry['category']);
            $compiled = $category === null ? null : self::compileTerm($entry['term'], $category, $entry['language']);
            if ($compiled === null) {
                continue;
            }

            if ($category === ProfanityCategory::Allow) {
                $allowed[] = $compiled;
            } else {
                $terms[] = $compiled;
            }
        }

        return new self($terms, $allowed);
    }

    /**
     * @param  array{terms: list<array<string, mixed>>, allowed: list<array<string, mixed>>}  $compiled
     */
    public static function fromCompiled(array $compiled): self
    {
        return new self($compiled['terms'], $compiled['allowed']);
    }

    /**
     * Plain arrays only, so the result can be cached.
     *
     * @return array{terms: list<array<string, mixed>>, allowed: list<array<string, mixed>>}
     */
    public function toCompiled(): array
    {
        return ['terms' => $this->terms, 'allowed' => $this->allowed];
    }

    public function termCount(): int
    {
        return count($this->terms) + count($this->allowed);
    }

    /**
     * Why an entry can't be used, or null when it is fine.
     */
    public static function validateTerm(string $term): ?string
    {
        $inner = trim(trim($term), '*');

        if (str_contains($inner, '*')) {
            return 'Wildcards (*) are only allowed at the start or the end.';
        }

        if (ProfanityNormalizer::normalizeTerm($inner, 3) === '') {
            return 'The entry needs at least one letter.';
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function compileTerm(string $term, ProfanityCategory $category, string $language): ?array
    {
        $term = trim($term);
        if (self::validateTerm($term) !== null) {
            return null;
        }

        $leading = str_starts_with($term, '*');
        $trailing = strlen($term) > 1 && str_ends_with($term, '*');
        $inner = trim($term, '*');
        $core3 = ProfanityNormalizer::normalizeTerm($inner, 3);
        $cjk = preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $core3) === 1;

        $compiled = [
            'term' => $term,
            'category' => $category->value,
            'language' => $language,
            'cjk' => $cjk,
            'weight' => mb_strlen(str_replace(' ', '', $core3), 'UTF-8'),
            'core' => [],
            'regex' => [],
        ];

        foreach ([3, 2] as $collapse) {
            $core = $collapse === 3 ? $core3 : ProfanityNormalizer::normalizeTerm($inner, 2);
            if ($cjk) {
                $core = str_replace(' ', '', $core);
            }

            $quoted = preg_quote($core, '/');
            $compiled['core'][$collapse] = $core;
            $compiled['regex'][$collapse] = $cjk
                ? '/('.$quoted.')/u'
                : '/'.($leading ? '\p{L}*' : '(?<!\p{L})').'('.$quoted.')'.($trailing ? '\p{L}*' : '(?!\p{L})').'/u';
        }

        return $compiled;
    }

    public function check(string $text): ProfanityResult
    {
        return $this->checkVariants($text, ProfanityNormalizer::variants($text));
    }

    /**
     * Replaces blocked parts of a player name with asterisks. Falls back to "Player" when nothing readable is left.
     */
    public function sanitizeName(string $name, ?ProfanityResult $result = null): string
    {
        $result ??= $this->check($name);
        if (! $result->blocked()) {
            return $name;
        }

        $masked = $this->mask($name, $result);

        return preg_match('/[\p{L}\p{N}]/u', $masked) === 1 ? $masked : self::FALLBACK_NAME;
    }

    /**
     * Replaces every character of the blocking matches (except whitespace) with an asterisk.
     */
    public function mask(string $text, ProfanityResult $result): string
    {
        $chars = mb_str_split(mb_scrub($text, 'UTF-8'), 1, 'UTF-8');

        foreach ($result->blockingMatches() as $match) {
            for ($i = $match->start; $i < $match->start + $match->length && $i < count($chars); $i++) {
                if (preg_match('/^\s$/u', $chars[$i]) !== 1) {
                    $chars[$i] = '*';
                }
            }
        }

        return implode('', $chars);
    }

    /**
     * Normalized forms and matches of a text, for the admin test box.
     *
     * @return array{variants: array<string, string>, result: ProfanityResult}
     */
    public function explain(string $text): array
    {
        $variants = ProfanityNormalizer::variants($text);

        $forms = [];
        foreach ($variants as $variant) {
            $forms[$variant->label] = $variant->text;
        }

        return ['variants' => $forms, 'result' => $this->checkVariants($text, $variants)];
    }

    /**
     * @param  list<NormalizedText>  $variants
     */
    private function checkVariants(string $text, array $variants): ProfanityResult
    {
        $allowedSpans = [];
        foreach ($variants as $variant) {
            if ($variant->collapse !== 3) {
                continue;
            }

            foreach ($this->allowed as $term) {
                array_push($allowedSpans, ...$this->find($term, $variant));
            }
        }

        $original = mb_str_split(mb_scrub($text, 'UTF-8'), 1, 'UTF-8');
        $matches = [];

        foreach ($variants as $variant) {
            foreach ($this->terms as $index => $term) {
                foreach ($this->find($term, $variant) as [$start, $end]) {
                    $key = $index.':'.$start;
                    if (isset($matches[$key]) || self::isAllowed($start, $end, $allowedSpans)) {
                        continue;
                    }

                    $matches[$key] = new ProfanityMatch(
                        $term['term'],
                        ProfanityCategory::from($term['category']),
                        $term['language'],
                        $start,
                        $end - $start + 1,
                        implode('', array_slice($original, $start, $end - $start + 1)),
                    );
                }
            }
        }

        $matches = array_values($matches);
        usort($matches, fn (ProfanityMatch $a, ProfanityMatch $b) => [$a->start, -$a->length] <=> [$b->start, -$b->length]);

        return new ProfanityResult($matches);
    }

    /**
     * @param  array<string, mixed>  $term
     * @return list<array{0: int, 1: int}> First and last original character index of each match.
     */
    private function find(array $term, NormalizedText $variant): array
    {
        $collapse = $variant->collapse;
        $subject = $term['cjk'] ? $variant->compact() : $variant;
        $core = $term['core'][$collapse];

        if ($core === '' || ! str_contains($subject->text, $core)) {
            return [];
        }

        if (preg_match_all($term['regex'][$collapse], $subject->text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            return [];
        }

        $spans = [];
        foreach ($found as $set) {
            [$coreText, $coreOffset] = $set[1];

            // A collapsed match must stand for at least as many letters as the entry has, so "con" never matches "coon".
            if ($subject->weight($coreOffset, strlen($coreText)) < $term['weight']) {
                continue;
            }

            $spans[] = $subject->originalSpan($set[0][1], strlen($set[0][0]));
        }

        return $spans;
    }

    /**
     * @param  list<array{0: int, 1: int}>  $allowedSpans
     */
    private static function isAllowed(int $start, int $end, array $allowedSpans): bool
    {
        foreach ($allowedSpans as [$allowedStart, $allowedEnd]) {
            if ($allowedStart <= $start && $end <= $allowedEnd) {
                return true;
            }
        }

        return false;
    }
}
