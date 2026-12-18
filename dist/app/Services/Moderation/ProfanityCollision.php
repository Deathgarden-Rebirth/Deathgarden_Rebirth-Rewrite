<?php

namespace App\Services\Moderation;

/**
 * Common words and sample sentences a filter entry would block.
 */
final class ProfanityCollision
{
    /**
     * @param  list<array{text: string, language: string}>  $words
     * @param  list<array{text: string, language: string}>  $sentences
     */
    public function __construct(
        public readonly array $words = [],
        public readonly array $sentences = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->words === [] && $this->sentences === [];
    }

    /**
     * @return array<string, list<string>> Language => words
     */
    public function wordsByLanguage(): array
    {
        $result = [];
        foreach ($this->words as $word) {
            $result[$word['language']][] = $word['text'];
        }
        ksort($result);

        return $result;
    }

    /**
     * Languages in which $text itself is one of the colliding common words.
     *
     * @return list<string>
     */
    public function languagesOfWord(string $text): array
    {
        $text = mb_strtolower(trim($text), 'UTF-8');

        return array_values(array_unique(array_column(
            array_filter($this->words, fn (array $word) => mb_strtolower($word['text'], 'UTF-8') === $text),
            'language',
        )));
    }

    /**
     * Phrases to offer instead of a single word.
     *
     * @return list<string>
     */
    public static function suggestions(string $term): array
    {
        $word = trim(trim($term), '*');

        return [
            "go {$word}",
            "just {$word}",
            "you {$word}",
            "i hope you {$word}",
            "{$word} bitch",
        ];
    }

    /**
     * @return array{words: list<array{text: string, language: string}>, sentences: list<array{text: string, language: string}>}
     */
    public function toArray(): array
    {
        return ['words' => $this->words, 'sentences' => $this->sentences];
    }

    /**
     * @param  array{words?: list<array{text: string, language: string}>, sentences?: list<array{text: string, language: string}>}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['words'] ?? [], $data['sentences'] ?? []);
    }
}
