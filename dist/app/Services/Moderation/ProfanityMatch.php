<?php

namespace App\Services\Moderation;

final class ProfanityMatch
{
    /**
     * @param  string  $term  The word list entry that matched.
     * @param  int  $start  First matched character in the original text.
     * @param  int  $length  Number of matched characters in the original text.
     * @param  string  $text  The matched part of the original text.
     */
    public function __construct(
        public readonly string $term,
        public readonly ProfanityCategory $category,
        public readonly string $language,
        public readonly int $start,
        public readonly int $length,
        public readonly string $text,
    ) {}

    /**
     * @return array{term: string, category: string, language: string, start: int, length: int, text: string}
     */
    public function toArray(): array
    {
        return [
            'term' => $this->term,
            'category' => $this->category->value,
            'language' => $this->language,
            'start' => $this->start,
            'length' => $this->length,
            'text' => $this->text,
        ];
    }
}
