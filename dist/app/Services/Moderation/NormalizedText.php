<?php

namespace App\Services\Moderation;

/**
 * One normalized form of a text. Every character remembers which characters of the original text it
 * came from, so matches can be highlighted or masked in the original.
 */
final class NormalizedText
{
    public readonly string $text;

    /** @var array<int, int> Byte offset in $text => character index */
    private array $byteToIndex = [];

    private ?NormalizedText $compact = null;

    /**
     * @param  list<array{c: string, s: int, e: int, w: int}>  $chars  Character, first and last original index, number of original letters it stands for.
     * @param  int  $collapse  Runs of this many equal characters were collapsed into one.
     */
    public function __construct(
        public readonly array $chars,
        public readonly int $collapse,
        public readonly string $label,
    ) {
        $text = '';
        foreach ($chars as $index => $char) {
            $this->byteToIndex[strlen($text)] = $index;
            $text .= $char['c'];
        }
        $this->byteToIndex[strlen($text)] = count($chars);
        $this->text = $text;
    }

    /**
     * The same text without spaces, for scripts that don't separate words (Chinese).
     */
    public function compact(): NormalizedText
    {
        return $this->compact ??= new NormalizedText(
            array_values(array_filter($this->chars, fn (array $char) => $char['c'] !== ' ')),
            $this->collapse,
            $this->label.', no spaces',
        );
    }

    /**
     * @return array{0: int, 1: int} First and last character index in the original text.
     */
    public function originalSpan(int $byteOffset, int $byteLength): array
    {
        [$first, $last] = $this->indexRange($byteOffset, $byteLength);

        return [$this->chars[$first]['s'], $this->chars[$last]['e']];
    }

    /**
     * Number of original letters behind a byte range, spaces not counted.
     */
    public function weight(int $byteOffset, int $byteLength): int
    {
        [$first, $last] = $this->indexRange($byteOffset, $byteLength);

        $weight = 0;
        for ($i = $first; $i <= $last; $i++) {
            if ($this->chars[$i]['c'] !== ' ') {
                $weight += $this->chars[$i]['w'];
            }
        }

        return $weight;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function indexRange(int $byteOffset, int $byteLength): array
    {
        $first = $this->byteToIndex[$byteOffset];
        $last = max($first, $this->byteToIndex[$byteOffset + $byteLength] - 1);

        return [$first, $last];
    }
}
