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
            self::Moderator => 'Playtester patchline in the launcher.',
            self::Playtester => 'Playtester patchline in the launcher.',
        };
    }

    /**
     * Higher roles include what lower roles may do (patchlines): Admin > Moderator > Playtester.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Admin => 3,
            self::Moderator => 2,
            self::Playtester => 1,
        };
    }

    public function includes(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }
}
