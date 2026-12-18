<?php

namespace App\Enums\Auth;

use Spatie\Permission\Models\Role;

enum Roles: string
{
    case Admin = 'admin';

    case Moderator = 'moderator';

    case Playtester = 'playtester';

    public function getRole(): Role
    {
        return Role::findByName($this->value);
    }

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Moderator => 'Moderator',
            self::Playtester => 'Playtester',
        };
    }

    /**
     * What the role gives, for the admin area.
     */
    public function description(): string
    {
        return match ($this) {
            self::Admin => 'Dev and playtester patchlines in the launcher. Can change roles.',
            self::Moderator => 'Moderation only: no test patchlines and no game patching.',
            self::Playtester => 'Playtester patchline in the launcher. No admin area.',
        };
    }

    /**
     * Order for showing a user's highest role (Admin > Moderator > Playtester). Access is not ranked:
     * each role has its own permissions, and the patchlines list their roles (Patchline::allowedRoles).
     */
    public function rank(): int
    {
        return match ($this) {
            self::Admin => 3,
            self::Moderator => 2,
            self::Playtester => 1,
        };
    }
}
