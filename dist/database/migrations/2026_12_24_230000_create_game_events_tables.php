<?php

use App\Enums\Auth\Permissions;
use App\Enums\Auth\Roles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Events with a reward track (event pass or event challenges), managed on the Events page of the admin area.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_events', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('type', 20);
            $table->string('status', 20)->default('draft')->index();
            // Texts per language code
            $table->json('name');
            $table->json('description');
            $table->json('theme');
            $table->json('characters');
            // SeasonalEvent value: decoration, fireworks and the event map while the event runs
            $table->string('decoration', 50)->nullable();
            // Currency instead of an item the player already owns, per item quality
            $table->json('compensation');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->unsignedSmallInteger('claim_days')->default(7);
            // Set once the unclaimed rewards were sent to the inboxes
            $table->dateTime('settled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('game_event_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_event_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignUuid('set_item_id')->nullable();
            $table->string('character', 30)->nullable();
            // Own title per language; without one the game shows the name of the set
            $table->json('title');
            $table->timestamps();
        });

        Schema::create('game_event_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_event_page_id')->constrained()->cascadeOnDelete();
            // Over the whole track, starting at 1
            $table->unsignedSmallInteger('position');
            $table->string('reward_type', 20);
            // CurrencyA/B/C or the uuid of a catalog item
            $table->string('reward_id', 36);
            $table->unsignedInteger('amount')->default(1);
            // Experience from the previous tier to this one, 0 on challenge tracks
            $table->unsignedInteger('required_xp')->default(0);
            $table->timestamps();
        });

        Schema::create('game_event_challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_event_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('blueprint_path');
            $table->string('faction', 20);
            $table->unsignedInteger('completion_value');
            $table->foreignId('timed_challenge_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('game_event_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_data_id')->constrained('player_data')->cascadeOnDelete();
            $table->unsignedInteger('xp')->default(0);
            $table->timestamps();
            $table->unique(['game_event_id', 'player_data_id']);
        });

        Schema::create('game_event_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_event_tier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_data_id')->constrained('player_data')->cascadeOnDelete();
            // What the player really got: the reward, or currency when the item was already owned
            $table->string('reward_type', 20);
            $table->string('reward_id', 36);
            $table->unsignedInteger('amount');
            $table->boolean('compensated')->default(false);
            $table->boolean('mailed')->default(false);
            $table->timestamps();
            // One reward per tier and player, whatever calls come in at the same time
            $table->unique(['game_event_tier_id', 'player_data_id']);
        });

        // Challenges that belong to an event: only shown to the players who can see the event
        Schema::table('timed_challenges', function (Blueprint $table) {
            $table->foreignId('game_event_id')->nullable()->constrained()->cascadeOnDelete();
        });

        // Permission for the Events admin tool, granted to the admin role only
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $permission = Permission::findOrCreate(Permissions::GAME_EVENTS->value);
        Role::findOrCreate(Roles::Admin->value)->givePermissionTo($permission);
    }

    public function down(): void
    {
        Schema::table('timed_challenges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('game_event_id');
        });
        Schema::dropIfExists('game_event_claims');
        Schema::dropIfExists('game_event_progress');
        Schema::dropIfExists('game_event_challenges');
        Schema::dropIfExists('game_event_tiers');
        Schema::dropIfExists('game_event_pages');
        Schema::dropIfExists('game_events');
        Permission::where('name', Permissions::GAME_EVENTS->value)->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
