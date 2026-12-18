<?php

use App\Enums\Auth\Permissions;
use App\Enums\Auth\Roles;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Moderators moderate; they don't patch the game. file-upload opens Game Updates (versions, paks, mods),
     * Launcher and Match Configuration, so make sure the moderator role doesn't have it, whatever was
     * given by hand. Their launcher patchlines are limited in code (Patchline::allowedRoles).
     */
    public function up(): void
    {
        $role = Role::where('name', Roles::Moderator->value)->first();
        $permission = Permission::where('name', Permissions::FILE_UPLOAD->value)->first();

        if ($role !== null && $permission !== null && $role->hasPermissionTo($permission)) {
            $role->revokePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Nothing to restore: the seeder never gave moderators this permission.
    }
};
