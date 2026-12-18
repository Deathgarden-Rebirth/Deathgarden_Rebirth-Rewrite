<?php

use App\Http\Middleware\RejectBannedPlayers;
use App\Models\User\Ban;
use App\Models\User\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function () {
    config([
        'database.default' => 'sqlite',
        'database.connections.sqlite.database' => ':memory:',
        'database.connections.sqlite.url' => null,
        'moderation.reject_banned_players' => true,
        'moderation.reject_banned_status' => 401,
    ]);
    DB::purge('sqlite');

    Schema::create('users', function (Blueprint $table) {
        $table->uuid('id')->primary();
        $table->unsignedBigInteger('steam_id')->default(0);
        $table->string('last_known_username')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });
    Schema::create('bans', function (Blueprint $table) {
        $table->id();
        $table->uuid('user_id');
        $table->string('ban_reason');
        $table->dateTime('start_date');
        $table->dateTime('end_date');
        $table->timestamps();
    });
    Schema::create('player_presences', function (Blueprint $table) {
        $table->uuid('user_id')->primary();
        $table->string('game_state', 32)->nullable();
        $table->string('game_version', 32)->nullable();
        $table->timestamp('last_seen_at');
    });

    $this->player = User::forceCreate(['id' => (string) Str::uuid(), 'steam_id' => 1, 'last_known_username' => 'Player']);
});

function banPlayer(User $user, string $start = '-1 hour', string $end = '+1 day'): Ban
{
    $ban = new Ban();
    $ban->user_id = $user->id;
    $ban->ban_reason = 'Chat: offensive language';
    $ban->start_date = now()->modify($start);
    $ban->end_date = now()->modify($end);
    $ban->save();

    return $ban;
}

function heartbeat(User $user)
{
    return test()->actingAs($user)->postJson('/api/v1/me/richPresence', ['online' => true, 'gameState' => 'Arena', 'gameVersion' => 'te']);
}

test('a banned player only gets rejected on the heartbeat', function () {
    banPlayer($this->player);

    heartbeat($this->player)->assertStatus(401)->assertJson(['message' => 'Unauthenticated.', 'reason' => 'banned']);
    expect(DB::table('player_presences')->count())->toBe(0);

    expect($this->actingAs($this->player)->getJson('/api/v1/messages/count')->status())->not->toBe(401);
    expect($this->actingAs($this->player)->postJson('/api/v1/gameDataAnalytics/batch', [])->status())->not->toBe(401);
    expect($this->actingAs($this->player)->postJson('/moderation/check/chat', [])->status())->not->toBe(401);
});

test('a banned player can still log in and read the ban status', function () {
    banPlayer($this->player);

    $this->actingAs($this->player)->getJson('/api/v1/players/ban/status')
        ->assertOk()
        ->assertJson(['IsBanned' => true]);
    // Reaches the login (fails validation instead of being rejected)
    $this->actingAs($this->player)->postJson('/api/v1/auth/provider/steam/login', [])->assertStatus(422);
    $this->getJson('/api/v1/healthcheck')->assertOk();
});

test('players without an active ban are not affected', function () {
    banPlayer($this->player, '-10 days', '-1 day');
    $other = User::forceCreate(['id' => (string) Str::uuid(), 'steam_id' => 2]);
    banPlayer($other, '+1 day', '+2 days');

    heartbeat($this->player)->assertOk();
    heartbeat($other)->assertOk();
});

test('creating and removing a ban takes effect without waiting for the cache', function () {
    heartbeat($this->player)->assertOk();
    expect(Cache::get(RejectBannedPlayers::CACHE_KEY.$this->player->id))->toBe(0);

    $ban = banPlayer($this->player);
    heartbeat($this->player)->assertStatus(401);

    $ban->delete();
    heartbeat($this->player)->assertOk();
});

test('the status can be 403 and the rejection can be switched off', function () {
    banPlayer($this->player);

    config(['moderation.reject_banned_status' => 403]);
    heartbeat($this->player)->assertStatus(403);

    config(['moderation.reject_banned_players' => false]);
    heartbeat($this->player)->assertOk();
});

test('the status can be 451 for the patched client and unknown values fall back to 451', function () {
    banPlayer($this->player);

    config(['moderation.reject_banned_status' => 451]);
    heartbeat($this->player)->assertStatus(451)->assertJson(['reason' => 'banned']);

    config(['moderation.reject_banned_status' => 500]);
    heartbeat($this->player)->assertStatus(451);
});

test('rejections are logged once per player and minute', function () {
    banPlayer($this->player);
    Log::spy();

    heartbeat($this->player);
    heartbeat($this->player);

    Log::shouldHaveReceived('info')->once();
});
