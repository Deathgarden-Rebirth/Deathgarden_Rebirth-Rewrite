<?php

namespace App\Enums\Game;

enum PlayerReportReason: string
{
    case Other = 'other';
    case DevImpersonation = 'PlayerDevImpersonation';
    case InappropriateName = 'InappropriateNameLanguage';

    case hackingExploiting = 'HackingExploiting';

    case Griefing = 'GriefingToxicBehavior';

    case LeavingGameHarrasment = 'LeavingGameAFKHarassment';

    /**
     * Name for the admin area.
     */
    public function label(): string
    {
        return match ($this) {
            self::Other => 'Other',
            self::DevImpersonation => 'Impersonating a developer',
            self::InappropriateName => 'Inappropriate name or language',
            self::hackingExploiting => 'Hacking or exploiting',
            self::Griefing => 'Griefing or toxic behaviour',
            self::LeavingGameHarrasment => 'Leaving, AFK or harassment',
        };
    }

    public static function labelFor(?string $value): string
    {
        return self::tryFrom((string) $value)?->label() ?? (string) $value;
    }
}
