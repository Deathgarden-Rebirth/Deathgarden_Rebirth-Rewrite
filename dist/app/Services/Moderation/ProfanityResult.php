<?php

namespace App\Services\Moderation;

final class ProfanityResult
{
    /**
     * @param  list<ProfanityMatch>  $matches  Sorted by position.
     */
    public function __construct(
        public readonly array $matches,
    ) {}

    public function blocked(): bool
    {
        return $this->blockingMatches() !== [];
    }

    /**
     * @return list<ProfanityMatch>
     */
    public function blockingMatches(): array
    {
        return array_values(array_filter($this->matches, fn (ProfanityMatch $match) => $match->category->blocks()));
    }

    /**
     * The most severe category among the matches.
     */
    public function category(): ?ProfanityCategory
    {
        $worst = null;
        foreach ($this->matches as $match) {
            if ($worst === null || $match->category->severity() > $worst->severity()) {
                $worst = $match->category;
            }
        }

        return $worst;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        return array_map(fn (ProfanityMatch $match) => $match->toArray(), $this->matches);
    }
}
