<?php

namespace App\Services\Moderation;

use Normalizer;

/**
 * Builds the normalized forms of a text the profanity matcher compares against:
 * NFKC, lower case, no diacritics or invisible characters, leetspeak and look-alike letters mapped,
 * punctuation turned into single spaces, spaced out letters joined ("n i g g a") and repeated letters collapsed.
 */
final class ProfanityNormalizer
{
    /** Input beyond this length is not checked. Game chat messages are much shorter. */
    public const MAX_LENGTH = 1000;

    private const LEET = [
        '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '6' => 'g', '7' => 't', '8' => 'b', '9' => 'g',
        '@' => 'a', '$' => 's', '!' => 'i', '|' => 'i', '€' => 'e', '¡' => 'i',
    ];

    // Cyrillic and Greek letters that look like Latin ones, used in otherwise Latin words.
    private const TO_LATIN = [
        'а' => 'a', 'е' => 'e', 'о' => 'o', 'р' => 'p', 'с' => 'c', 'у' => 'y', 'х' => 'x', 'к' => 'k',
        'і' => 'i', 'ј' => 'j', 'ѕ' => 's', 'һ' => 'h', 'ԁ' => 'd', 'ӏ' => 'l',
        'α' => 'a', 'ε' => 'e', 'ι' => 'i', 'κ' => 'k', 'ν' => 'v', 'ο' => 'o', 'ρ' => 'p', 'τ' => 't', 'υ' => 'u', 'χ' => 'x',
    ];

    // Latin letters that look like Cyrillic ones, used in otherwise Cyrillic words.
    private const TO_CYRILLIC = [
        'a' => 'а', 'e' => 'е', 'o' => 'о', 'p' => 'р', 'c' => 'с', 'y' => 'у', 'x' => 'х', 'k' => 'к',
    ];

    private const SPECIAL = [
        'ß' => 'ss', 'ı' => 'i', 'ø' => 'o', 'æ' => 'ae', 'œ' => 'oe', 'đ' => 'd', 'ð' => 'd', 'þ' => 'th',
    ];

    // Only used when the intl extension is missing.
    private const DIACRITICS_FALLBACK = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ā' => 'a', 'ă' => 'a', 'ą' => 'a',
        'ç' => 'c', 'ć' => 'c', 'č' => 'c', 'ď' => 'd', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ę' => 'e', 'ě' => 'e',
        'ğ' => 'g', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i', 'ñ' => 'n', 'ń' => 'n', 'ň' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ō' => 'o', 'ő' => 'o', 'ř' => 'r', 'ś' => 's', 'š' => 's', 'ş' => 's',
        'ť' => 't', 'ţ' => 't', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ū' => 'u', 'ů' => 'u', 'ű' => 'u',
        'ý' => 'y', 'ÿ' => 'y', 'ź' => 'z', 'ż' => 'z', 'ž' => 'z', 'ё' => 'е', 'й' => 'и',
    ];

    /** @var array<string, bool> */
    private static array $letterCache = [];

    /**
     * All forms of a text worth matching against. Identical forms are only returned once.
     *
     * @return list<NormalizedText>
     */
    public static function variants(string $text): array
    {
        $base = self::fold($text);
        $variants = [];

        foreach ([false, true] as $leet) {
            $words = self::separate(self::unifyScripts(self::leet($base, $leet)));
            $forms = ['' => $words];

            $joined = self::joinSingleLetters($words);
            if ($joined !== null) {
                $forms[', joined'] = $joined;
            }

            foreach ($forms as $formLabel => $form) {
                foreach ([3, 2] as $collapse) {
                    $label = ($leet ? 'leetspeak' : 'plain').$formLabel.($collapse === 2 ? ', doubles collapsed' : '');
                    $normalized = new NormalizedText(self::collapse($form, $collapse), $collapse, $label);
                    $variants[$collapse.'|'.$normalized->text] ??= $normalized;
                }
            }
        }

        return array_values($variants);
    }

    /**
     * Normalized form of a word list entry (no leetspeak, so entries are written with plain letters).
     */
    public static function normalizeTerm(string $term, int $collapse): string
    {
        $chars = self::collapse(self::separate(self::unifyScripts(self::leet(self::fold($term), false))), $collapse);

        return implode('', array_column($chars, 'c'));
    }

    public static function isLetter(string $char): bool
    {
        return self::$letterCache[$char] ??= preg_match('/^\p{L}$/u', $char) === 1;
    }

    /**
     * Case, compatibility and diacritic folding per original character.
     *
     * @return list<array{c: string, s: int, e: int, w: int}>
     */
    private static function fold(string $text): array
    {
        $text = mb_substr(mb_scrub($text, 'UTF-8'), 0, self::MAX_LENGTH, 'UTF-8');
        $chars = [];

        foreach (mb_str_split($text, 1, 'UTF-8') as $index => $char) {
            $folded = strlen($char) === 1 ? strtolower($char) : self::foldChar($char);
            if ($folded === '') {
                continue;
            }

            foreach (mb_str_split($folded, 1, 'UTF-8') as $part) {
                $chars[] = ['c' => $part, 's' => $index, 'e' => $index, 'w' => 1];
            }
        }

        return $chars;
    }

    private static function foldChar(string $char): string
    {
        // Zero-width characters, soft hyphens, variation selectors and stray combining marks
        if (preg_match('/^[\p{Cf}\p{Mn}\p{Me}]$/u', $char) === 1) {
            return '';
        }

        $codePoint = mb_ord($char, 'UTF-8');

        if (class_exists(Normalizer::class)) {
            $char = Normalizer::normalize($char, Normalizer::FORM_KC) ?: $char;
        }

        $char = strtr(mb_strtolower($char, 'UTF-8'), self::SPECIAL);

        // Decomposing Hangul or Kana would split them into parts, so only strip marks below the CJK blocks.
        if ($codePoint !== false && $codePoint < 0x2E80) {
            $char = self::stripMarks($char);
        }

        return $char;
    }

    private static function stripMarks(string $char): string
    {
        if (class_exists(Normalizer::class)) {
            $decomposed = Normalizer::normalize($char, Normalizer::FORM_D);
            if ($decomposed !== false) {
                return preg_replace('/[\p{Mn}\p{Me}]+/u', '', $decomposed) ?? $char;
            }
        }

        return strtr($char, self::DIACRITICS_FALLBACK);
    }

    /**
     * Digits next to a letter and symbols in front of a letter become the letters they stand for
     * ("n1gg3r", "@sshole"), so "gg 2 ez" and "idiot!" stay as they are.
     *
     * @param  list<array{c: string, s: int, e: int, w: int}>  $chars
     * @return list<array{c: string, s: int, e: int, w: int}>
     */
    private static function leet(array $chars, bool $enabled): array
    {
        if (! $enabled) {
            return $chars;
        }

        // A few passes so chains like "5h17" resolve from the letters outwards.
        for ($pass = 0; $pass < 3; $pass++) {
            $changed = false;

            foreach ($chars as $i => $char) {
                $replacement = self::LEET[$char['c']] ?? null;
                if ($replacement === null) {
                    continue;
                }

                $previousIsLetter = $i > 0 && self::isLetter($chars[$i - 1]['c']);
                $nextIsLetter = isset($chars[$i + 1]) && self::isLetter($chars[$i + 1]['c']);
                $isDigit = ctype_digit($char['c']);

                if ($isDigit ? ($previousIsLetter || $nextIsLetter) : $nextIsLetter) {
                    $chars[$i]['c'] = $replacement;
                    $changed = true;
                }
            }

            if (! $changed) {
                break;
            }
        }

        return $chars;
    }

    /**
     * Per word: Cyrillic look-alikes in a Latin word become Latin, Latin look-alikes in a Cyrillic word become Cyrillic.
     *
     * @param  list<array{c: string, s: int, e: int, w: int}>  $chars
     * @return list<array{c: string, s: int, e: int, w: int}>
     */
    private static function unifyScripts(array $chars): array
    {
        $count = count($chars);
        $start = 0;

        while ($start < $count) {
            if (! self::isLetter($chars[$start]['c'])) {
                $start++;

                continue;
            }

            $end = $start;
            $hasLatin = $hasCyrillic = false;
            while ($end < $count && self::isLetter($chars[$end]['c'])) {
                $char = $chars[$end]['c'];
                if (strlen($char) === 1) {
                    $hasLatin = true;
                } elseif (! isset(self::TO_LATIN[$char]) && preg_match('/^\p{Cyrillic}$/u', $char) === 1) {
                    $hasCyrillic = true;
                }
                $end++;
            }

            if ($hasCyrillic || $hasLatin) {
                $map = $hasCyrillic ? self::TO_CYRILLIC : self::TO_LATIN;
                for ($i = $start; $i < $end; $i++) {
                    $chars[$i]['c'] = $map[$chars[$i]['c']] ?? $chars[$i]['c'];
                }
            }

            $start = $end;
        }

        return $chars;
    }

    /**
     * Everything that isn't a letter becomes a word separator; separators are merged into one space.
     *
     * @param  list<array{c: string, s: int, e: int, w: int}>  $chars
     * @return list<array{c: string, s: int, e: int, w: int}>
     */
    private static function separate(array $chars): array
    {
        $result = [];

        foreach ($chars as $char) {
            if (self::isLetter($char['c'])) {
                $result[] = $char;

                continue;
            }

            $last = count($result) - 1;
            if ($last >= 0 && $result[$last]['c'] !== ' ') {
                $result[] = ['c' => ' ', 's' => $char['s'], 'e' => $char['e'], 'w' => 0];
            }
        }

        if ($result !== [] && end($result)['c'] === ' ') {
            array_pop($result);
        }

        return $result;
    }

    /**
     * Joins runs of three or more single letters ("k y s", "f.a.g"). Null when there is no such run.
     *
     * @param  list<array{c: string, s: int, e: int, w: int}>  $chars
     * @return list<array{c: string, s: int, e: int, w: int}>|null
     */
    private static function joinSingleLetters(array $chars): ?array
    {
        $count = count($chars);
        $isSingle = fn (int $i) => $chars[$i]['c'] !== ' '
            && ($i === 0 || $chars[$i - 1]['c'] === ' ')
            && ($i === $count - 1 || $chars[$i + 1]['c'] === ' ');

        $drop = [];
        $i = 0;
        while ($i < $count) {
            if (! $isSingle($i)) {
                $i++;

                continue;
            }

            $run = [$i];
            $next = $i + 2;
            while ($next < $count && $isSingle($next)) {
                $run[] = $next;
                $next += 2;
            }

            if (count($run) >= 3) {
                foreach (array_slice($run, 1) as $letter) {
                    $drop[$letter - 1] = true;
                }
            }

            $i = end($run) + 1;
        }

        if ($drop === []) {
            return null;
        }

        return array_values(array_filter($chars, fn (int $index) => ! isset($drop[$index]), ARRAY_FILTER_USE_KEY));
    }

    /**
     * Collapses runs of $minimum or more equal letters into one.
     *
     * @param  list<array{c: string, s: int, e: int, w: int}>  $chars
     * @return list<array{c: string, s: int, e: int, w: int}>
     */
    private static function collapse(array $chars, int $minimum): array
    {
        $result = [];
        $count = count($chars);
        $i = 0;

        while ($i < $count) {
            $end = $i + 1;
            while ($end < $count && $chars[$end]['c'] === $chars[$i]['c']) {
                $end++;
            }

            if ($end - $i >= $minimum && $chars[$i]['c'] !== ' ') {
                $result[] = [
                    'c' => $chars[$i]['c'],
                    's' => $chars[$i]['s'],
                    'e' => $chars[$end - 1]['e'],
                    'w' => array_sum(array_column(array_slice($chars, $i, $end - $i), 'w')),
                ];
            } else {
                array_push($result, ...array_slice($chars, $i, $end - $i));
            }

            $i = $end;
        }

        return $result;
    }
}
