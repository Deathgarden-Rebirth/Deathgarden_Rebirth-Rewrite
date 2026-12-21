<?php

namespace App\Enums\Launcher;

use App\Enums\Auth\Roles;

enum Patchline: int
{
    case LIVE = 0;
    case DEV = 1;
    case PLAYTESTER = 2;

    public static function tryFromName(string $name): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->name === $name) {
                return $case;
            }
        }
        return null;
    }

    public function getNeededRole(): ?Roles {
        return match($this) {
            self::LIVE => null,
            self::DEV => Roles::Admin,
            self::PLAYTESTER => Roles::Playtester,
        };
    }

    /**
     * Roles that get this patchline in the launcher, null when everyone does.
     * Admins get every patchline; moderators only get live, they don't test or patch the game.
     *
     * @return list<Roles>|null
     */
    public function allowedRoles(): ?array {
        return match($this) {
            self::LIVE => null,
            self::DEV => [Roles::Admin],
            self::PLAYTESTER => [Roles::Admin, Roles::Playtester],
        };
    }
}
