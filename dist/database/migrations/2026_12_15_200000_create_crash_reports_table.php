<?php

use App\Enums\Auth\Permissions;
use App\Enums\Auth\Roles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Crash summaries sent by the game's crash reporter (Engine/Binaries/Win64/CrashReportClient.exe).
     * The minidump itself goes to BugSplat; this table links to it.
     */
    public function up(): void
    {
        Schema::create('crash_reports', function (Blueprint $table) {
            $table->id();
            $table->string('crash_guid', 100)->unique();
            // The reporter reads the Steam id from the Steam client's registry key: not verified
            $table->string('steam_id', 20)->nullable()->index();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('game_version', 64)->index();
            $table->string('engine_version', 64)->nullable();
            $table->string('build_configuration', 32)->nullable();
            $table->string('crash_type', 32)->nullable();
            $table->unsignedInteger('seconds_since_start')->nullable();
            $table->string('os', 128)->nullable();
            $table->string('cpu', 128)->nullable();
            $table->string('gpu', 128)->nullable();
            $table->unsignedSmallInteger('ram_gb')->nullable();
            // Set when the game runs under Wine/Proton (Linux, Steam Deck)
            $table->string('wine_version', 32)->nullable();
            $table->string('wine_host', 128)->nullable();
            $table->string('language', 16)->nullable();
            $table->boolean('unattended')->default(false);
            // First module of the call stack that isn't Windows itself, and its first three frames
            $table->string('crash_module', 64)->nullable()->index();
            $table->string('signature', 191)->nullable()->index();
            $table->text('error_message')->nullable();
            $table->text('callstack')->nullable();
            $table->text('comment')->nullable();
            $table->string('bugsplat_crash_id', 32)->nullable();
            $table->string('bugsplat_url')->nullable();
            $table->string('reporter_version', 16)->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        // Permission for the Crash Reports admin tool, granted to the admin role
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $permission = Permission::findOrCreate(Permissions::CRASH_REPORTS->value);
        Role::findOrCreate(Roles::Admin->value)->givePermissionTo($permission);
    }

    public function down(): void
    {
        Schema::dropIfExists('crash_reports');
        Permission::where('name', Permissions::CRASH_REPORTS->value)->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
