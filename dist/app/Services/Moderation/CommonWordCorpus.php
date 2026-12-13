<?php

namespace App\Services\Moderation;

/**
 * Common words and sample sentences of every supported language (database/data/common-words and
 * database/data/sample-sentences), with their normalized forms for a quick pre-check.
 */
final class CommonWordCorpus
{
    public const KIND_WORD = 'word';

    public const KIND_SENTENCE = 'sentence';

    /**
     * @param  list<array{text: string, language: string, kind: string, forms: string}>  $entries
     *     forms: every normalized form of the text without spaces, one per line.
     */
    private function __construct(
        public readonly array $entries,
    ) {}

    public static function defaultWordDirectory(): string
    {
        return database_path('data/common-words');
    }

    public static function defaultSentenceDirectory(): string
    {
        return database_path('data/sample-sentences');
    }

    public static function fromDirectories(?string $wordDirectory = null, ?string $sentenceDirectory = null): self
    {
        $entries = [];

        foreach ([
            self::KIND_WORD => $wordDirectory ?? self::defaultWordDirectory(),
            self::KIND_SENTENCE => $sentenceDirectory ?? self::defaultSentenceDirectory(),
        ] as $kind => $directory) {
            foreach (self::readDirectory($directory) as $language => $lines) {
                foreach ($lines as $line) {
                    $forms = array_unique(array_map(
                        fn (NormalizedText $variant) => str_replace(' ', '', $variant->text),
                        ProfanityNormalizer::variants($line),
                    ));

                    $entries[] = ['text' => $line, 'language' => $language, 'kind' => $kind, 'forms' => implode("\n", $forms)];
                }
            }
        }

        return new self($entries);
    }

    /**
     * @param  array{entries: list<array{text: string, language: string, kind: string, forms: string}>}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['entries']);
    }

    /**
     * @return array{entries: list<array{text: string, language: string, kind: string, forms: string}>}
     */
    public function toArray(): array
    {
        return ['entries' => $this->entries];
    }

    /**
     * Changes when a list file changes, for cache keys.
     */
    public static function fingerprint(?string $wordDirectory = null, ?string $sentenceDirectory = null): string
    {
        $parts = [];
        foreach ([$wordDirectory ?? self::defaultWordDirectory(), $sentenceDirectory ?? self::defaultSentenceDirectory()] as $directory) {
            foreach (glob(rtrim($directory, '/\\').DIRECTORY_SEPARATOR.'*.txt') ?: [] as $file) {
                $parts[] = basename($file).':'.filesize($file).':'.filemtime($file);
            }
        }

        return md5(implode('|', $parts));
    }

    /**
     * @return array<string, list<string>> Language => lines
     */
    private static function readDirectory(string $directory): array
    {
        $result = [];

        foreach (glob(rtrim($directory, '/\\').DIRECTORY_SEPARATOR.'*.txt') ?: [] as $file) {
            $language = basename($file, '.txt');

            foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $line = trim(str_replace("\u{FEFF}", '', $line));
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }

                $result[$language][] = $line;
            }
        }

        return $result;
    }
}
