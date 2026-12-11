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
     * Storage for the match analytics the game sends to gameDataAnalytics(/batch).
     * The per-match and per-player summaries are kept forever, the raw gm_* events are pruned after 90 days.
     */
    public function up(): void
    {
        // One row per match, from the host's EndOfMatchMetric
        Schema::create('analytics_matches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('game_version', 64)->nullable();
            $table->string('biome', 128)->nullable()->index();
            $table->string('weather', 128)->nullable();
            $table->bigInteger('random_seed')->nullable();
            $table->unsignedInteger('round_length')->nullable();
            $table->unsignedTinyInteger('runner_count')->nullable();
            $table->unsignedTinyInteger('hunter_count')->nullable();
            $table->boolean('exit_opened')->nullable();
            $table->string('exit_open_reason', 64)->nullable();
            $table->boolean('objectives_completed')->nullable();
            $table->unsignedTinyInteger('captured_objectives')->nullable();
            $table->float('hit_detection_error_rate')->nullable();
            // The full EndOfMatchMetric data, so later charts can use fields that are not columns yet
            $table->json('raw');
            $table->timestamps();
            $table->index('created_at');
        });

        // One row per player of a match, from the EndOfMatchMetric
        Schema::create('analytics_match_players', function (Blueprint $table) {
            $table->id();
            $table->uuid('analytics_match_id')->index();
            // playerUniqueId of the analytics, without a constraint so the row survives a deleted user
            $table->uuid('user_id')->nullable()->index();
            $table->string('faction', 16);
            $table->string('role', 64)->nullable();
            $table->string('state', 32)->nullable();
            $table->unsignedInteger('downs')->default(0);
            $table->unsignedInteger('executions')->default(0);
            $table->unsignedInteger('revives')->default(0);
            $table->unsignedInteger('damage_to_hunter')->default(0);
            $table->unsignedInteger('damage_taken')->default(0);
            $table->unsignedInteger('blood_banked')->default(0);
            $table->unsignedInteger('chases')->default(0);
            $table->unsignedInteger('chases_escaped')->default(0);
            $table->unsignedInteger('shots_fired')->default(0);
            $table->unsignedInteger('character_hits')->default(0);
            $table->unsignedInteger('headshots')->default(0);
            $table->unsignedInteger('ping_average')->nullable();
            // [{weapon, shots, hits, characterHits, headshots}] with the instance suffix (_0, _2 ...) removed
            $table->json('weapons');
            $table->json('perks');
            // The player's full round analytics
            $table->json('raw');
            $table->timestamps();
            $table->unique(['analytics_match_id', 'user_id']);
        });

        // Character, powers, perks and cosmetics per player, from gm_player_loadout_completed
        Schema::create('analytics_loadouts', function (Blueprint $table) {
            $table->id();
            $table->uuid('analytics_match_id')->index();
            $table->uuid('user_id')->nullable()->index();
            $table->string('faction', 16);
            $table->string('character', 64)->index();
            $table->string('gender', 16)->nullable();
            $table->json('powers');
            $table->json('perks');
            $table->json('cosmetics');
            $table->timestamps();
            $table->unique(['analytics_match_id', 'user_id']);
        });

        // Raw gm_* events with map positions, pruned after 90 days (see AnalyticsEvent::prunable)
        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->uuid('analytics_match_id')->index();
            $table->string('event_type', 64);
            $table->unsignedInteger('event_order')->nullable();
            $table->dateTime('event_time', 3)->nullable();
            $table->uuid('player_id')->nullable();
            $table->float('pos_x')->nullable();
            $table->float('pos_y')->nullable();
            $table->float('pos_z')->nullable();
            // All other fields of the event
            $table->json('data');
            $table->timestamp('created_at')->nullable()->index();
            $table->index(['event_type', 'created_at']);
        });

        // Permission for the Match Analytics admin tool, granted to the admin role
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $permission = Permission::findOrCreate(Permissions::MATCH_ANALYTICS->value);
        Role::findOrCreate(Roles::Admin->value)->givePermissionTo($permission);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
        Schema::dropIfExists('analytics_loadouts');
        Schema::dropIfExists('analytics_match_players');
        Schema::dropIfExists('analytics_matches');

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::where('name', Permissions::MATCH_ANALYTICS->value)->delete();
    }
};
