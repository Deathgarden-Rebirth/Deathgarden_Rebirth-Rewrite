<?php

use App\Models\Admin\BadChatMessage;
use App\Models\User\User;
use App\Services\Moderation\ProfanityFilter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The real migrations need MySQL, so these tests build the few tables the endpoints touch in SQLite.
 */
beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
    DB::purge('sqlite');

    Schema::create('users', function (Blueprint $table) {
        $table->uuid('id')->primary();
        $table->unsignedBigInteger('steam_id')->default(0);
        $table->string('last_known_username')->nullable();
        $table->string('avatar_small')->nullable();
        $table->string('source', 20)->nullable();
        $table->rememberToken();
        $table->timestamps();
    });
    Schema::create('games', function (Blueprint $table) {
        $table->uuid('id')->primary();
        $table->string('status');
        $table->timestamps();
    });
    Schema::create('game_user', function (Blueprint $table) {
        $table->id();
        $table->uuid('game_id');
        $table->uuid('user_id');
        $table->string('side');
        $table->timestamps();
    });
    Schema::create('bad_chat_messages', function (Blueprint $table) {
        $table->id();
        $table->uuid('match_id')->nullable();
        $table->string('type', 16)->default('chat');
        $table->uuid('host_user_id');
        $table->uuid('user_id');
        $table->text('message');
        $table->string('category', 16)->nullable();
        $table->json('matches')->nullable();
        $table->string('language', 16)->nullable();
        $table->boolean('handled')->default(false);
        $table->uuid('handled_by_id')->nullable();
        $table->text('consequences')->nullable();
        $table->string('consequence', 32)->nullable();
        $table->timestamps();
    });

    ProfanityFilter::flushCache();

    $this->host = User::forceCreate(['id' => (string) Str::uuid(), 'steam_id' => 1, 'last_known_username' => 'Host']);
    $this->sender = User::forceCreate(['id' => (string) Str::uuid(), 'steam_id' => 2, 'last_known_username' => 'Sender']);
    $this->gameId = (string) Str::uuid();
});

function joinGame(string $gameId, User ...$users): void
{
    DB::table('games')->insert(['id' => $gameId, 'status' => 'Opened']);
    foreach ($users as $user) {
        DB::table('game_user')->insert(['game_id' => $gameId, 'user_id' => $user->id, 'side' => 'B']);
    }
}

test('a blocked chat message is answered with a plain text false and logged', function () {
    joinGame($this->gameId, $this->host, $this->sender);

    $response = $this->actingAs($this->host)->postJson('/moderation/check/chat', [
        'userId' => $this->sender->id,
        'language' => 'en',
        'message' => 'just k y s',
    ]);

    $response->assertOk();
    expect($response->getContent())->toBe('false')
        ->and($response->headers->get('Content-Type'))->toStartWith('text/plain');

    $logged = BadChatMessage::sole();
    expect($logged->user_id)->toBe($this->sender->id)
        ->and($logged->match_id)->toBe($this->gameId)
        ->and($logged->type)->toBe(BadChatMessage::TYPE_CHAT)
        ->and($logged->category)->toBe('insult')
        ->and($logged->matches[0]['term'])->toBe('kys');
});

test('a clean chat message is answered with true', function () {
    joinGame($this->gameId, $this->host, $this->sender);

    $response = $this->actingAs($this->host)->postJson('/moderation/check/chat', [
        'userId' => $this->sender->id,
        'language' => 'en',
        'message' => 'shit, the hunter is at the exit',
    ]);

    expect($response->getContent())->toBe('true')
        ->and(BadChatMessage::count())->toBe(0);
});

test('messages outside a match are not checked', function () {
    $response = $this->actingAs($this->host)->postJson('/moderation/check/chat', [
        'userId' => $this->sender->id,
        'language' => 'en',
        'message' => 'kys',
    ]);

    expect($response->getContent())->toBe('true')
        ->and(BadChatMessage::count())->toBe(0);
});

test('a failing filter lets the message through', function () {
    joinGame($this->gameId, $this->host, $this->sender);
    $this->mock(ProfanityFilter::class)->shouldReceive('check')->andThrow(new RuntimeException('broken'));

    $response = $this->actingAs($this->host)->postJson('/moderation/check/chat', [
        'userId' => $this->sender->id,
        'language' => 'en',
        'message' => 'kys',
    ]);

    expect($response->getContent())->toBe('true');
});

test('a player name with a slur comes back masked and is logged once', function () {
    $check = fn () => $this->actingAs($this->sender)->postJson('/moderation/check/username', [
        'userId' => $this->sender->id,
        'username' => 'xX_nigger_Xx',
    ]);

    $check()->assertOk()->assertJson(['UserId' => $this->sender->id, 'PlayerName' => 'xX_******_Xx']);
    $check();

    $logged = BadChatMessage::sole();
    expect($logged->type)->toBe(BadChatMessage::TYPE_USERNAME)
        ->and($logged->category)->toBe('slur');
});

test('a clean player name comes back unchanged', function () {
    $this->actingAs($this->sender)->postJson('/moderation/check/username', [
        'userId' => $this->sender->id,
        'username' => 'Scunthorpe Assassin',
    ])->assertJson(['PlayerName' => 'Scunthorpe Assassin']);

    expect(BadChatMessage::count())->toBe(0);
});
