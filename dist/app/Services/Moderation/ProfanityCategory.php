<?php

namespace App\Services\Moderation;

enum ProfanityCategory: string
{
    // Racial/ethnic, homophobic/transphobic, ableist and religious slurs.
    case Slur = 'slur';
    // Direct insults, harassment and self-harm incitement ("kys").
    case Insult = 'insult';
    // Ordinary swearing. Reported by the filter but never blocked.
    case Profanity = 'profanity';
    // Exceptions: a blocked match inside an allowed word or phrase is ignored.
    case Allow = 'allow';

    public function blocks(): bool
    {
        return $this === self::Slur || $this === self::Insult;
    }

    /**
     * Higher is worse. Used to pick the category of a message with several matches.
     */
    public function severity(): int
    {
        return match ($this) {
            self::Slur => 3,
            self::Insult => 2,
            self::Profanity => 1,
            self::Allow => 0,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Slur => 'Slur',
            self::Insult => 'Insult',
            self::Profanity => 'Profanity',
            self::Allow => 'Allowlist',
        };
    }
}
