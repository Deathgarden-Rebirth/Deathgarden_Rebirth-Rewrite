<?php

use App\Enums\Game\Faction;
use App\Http\Middleware\AdminPermissionCheck;
use App\Models\Admin\BadChatMessage;
use App\Models\Game\Inbox\InboxMessage;
use App\Models\Game\Matchmaking\Game;
use App\Models\Game\Moderation\ChatFilterSummary;
use App\Models\Game\Moderation\ChatModerationAction;
use App\Models\Game\Moderation\ChatMute;
use App\Models\Game\Moderation\MatchChatMessage;
use App\Models\User\Ban;
use App\Models\User\User;
use App\Services\Moderation\ChatFilterSummaries;
use App\Services\Moderation\ProfanityFilter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The real migrations need MySQL, so these tests build the tables they touch in SQLite
 * (the new consequence tables come from their real migration).
 */
beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
    DB::purge('sqlite');

    Schema::create('users', function (Blueprint $table) {
        $table->uuid('id')->primary();
        $table->unsignedBigInteger('steam_id')->default(0);
        $table->string('last_known_username')->nullable();
        $table->string('avatar_small')->nullable();
        $table->string('avatar_full')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });
    Schema::create('games', function (Blueprint $table) {
        $table->uuid('id')->primary();
        $table->string('status');
        $table->uuid('creator_user_id')->nullable();
        $table->unsignedBigInteger('match_configuration_id')->nullable();
        $table->timestamps();
    });
    Schema::create('game_user', function (Blueprint $table) {
        $table->id();
        $table->uuid('game_id');
        $table->uuid('user_id');
        $table->string('side');
        $table->timestamps();
    });
    Schema::create('archived_games', function (Blueprint $table) {
        $table->uuid('id')->primary();
        $table->string('dominant_faction')->nullable();
        $table->json('chat_messages')->nullable();
        $table->unsignedBigInteger('match_configuration_id')->nullable();
        $table->string('match_configuration')->nullable();
        $table->unsignedInteger('hunters')->nullable();
        $table->unsignedInteger('runners')->nullable();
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
    Schema::create('match_chat_messages', function (Blueprint $table) {
        $table->id();
        $table->uuid('match_id')->index();
        $table->uuid('user_id')->nullable();
        $table->text('message');
        $table->boolean('blocked')->default(false);
        $table->timestamp('created_at')->useCurrent();
    });
    Schema::create('inbox_messages', function (Blueprint $table) {
        $table->id();
        $table->timestamp('received')->index()->useCurrent();
        $table->uuid('user_id');
        $table->text('title');
        $table->text('body');
        $table->string('flag', 10);
        $table->string('tag', 30);
        $table->dateTime('expire_at')->nullable();
        $table->string('origin')->nullable();
        $table->json('claimable')->nullable();
        $table->boolean('has_claimed')->default(false);
        $table->unique(['user_id', 'received']);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('bans', function (Blueprint $table) {
        $table->id();
        $table->uuid('user_id');
        $table->string('ban_reason');
        $table->dateTime('start_date');
        $table->dateTime('end_date');
        $table->timestamps();
    });
    (require database_path('migrations/2026_12_14_150000_create_chat_consequence_tables.php'))->up();
    (require database_path('migrations/2024_02_14_205305_create_permission_tables.php'))->up();

    ProfanityFilter::flushCache();
    $this->withoutVite();
    $this->withoutMiddleware([AdminPermissionCheck::class]);
    Gate::before(fn () => true);

    $this->host = User::forceCreate(['id' => (string) Str::uuid(), 'steam_id' => 1, 'last_known_username' => 'Host']);
    $this->sender = User::forceCreate(['id' => (string) Str::uuid(), 'steam_id' => 2, 'last_known_username' => 'Sender']);
    $this->other = User::forceCreate(['id' => (string) Str::uuid(), 'steam_id' => 3, 'last_known_username' => 'Other']);
    $this->admin = User::forceCreate(['id' => (string) Str::uuid(), 'steam_id' => 4, 'last_known_username' => 'Admin']);

    $this->gameId = (string) Str::uuid();
    DB::table('games')->insert(['id' => $this->gameId, 'status' => 'Opened', 'creator_user_id' => $this->host->id]);
    foreach ([$this->host, $this->sender, $this->other] as $user) {
        DB::table('game_user')->insert(['game_id' => $this->gameId, 'user_id' => $user->id, 'side' => 'B']);
    }
});

function chatAs(User $host, User $sender, string $message): string
{
    return test()->actingAs($host)->postJson('/moderation/check/chat', [
        'userId' => $sender->id,
        'language' => 'en',
        'message' => $message,
    ])->getContent();
}

function handleEntry(BadChatMessage $message, array $input)
{
    return test()->actingAs(test()->admin)
        ->from('/admin/chat-filter')
        ->post('/admin/chat-filter/handle-message/'.$message->id, $input);
}

test('a finished match sends one masked summary per player with blocked messages, once', function () {
    chatAs($this->host, $this->sender, 'kys');
    chatAs($this->host, $this->sender, 'just kys');
    chatAs($this->host, $this->sender, 'you nigger');
    chatAs($this->host, $this->sender, 'gg wp');
    chatAs($this->host, $this->other, 'go die');
    chatAs($this->host, $this->host, 'hello');

    Game::find($this->gameId)->archiveGame(Faction::None);

    $senderInbox = InboxMessage::where('user_id', $this->sender->id)->sole();
    expect($senderInbox->title)->toBe('Chat filter notice')
        ->and($senderInbox->body)->toContain('k** (2x)')
        ->toContain('n*****')
        ->toContain('temporary suspensions')
        ->toContain('contact a moderator on the Deathgarden: Rebirth Discord.')
        ->toContain('The Deathgarden: Rebirth Team')
        ->not->toContain('nigger')
        ->not->toContain('http')
        ->and(InboxMessage::where('user_id', $this->other->id)->count())->toBe(1)
        ->and(InboxMessage::where('user_id', $this->host->id)->count())->toBe(0);

    expect(app(ChatFilterSummaries::class)->sendForMatch($this->gameId))->toBe(0)
        ->and(InboxMessage::count())->toBe(2)
        ->and(ChatFilterSummary::count())->toBe(2);
});

test('the safety net sends summaries of matches without chat for an hour, once', function () {
    chatAs($this->host, $this->sender, 'kys');

    $this->artisan('chat-filter:send-summaries')->assertSuccessful();
    expect(InboxMessage::count())->toBe(0);

    $this->travel(61)->minutes();
    $this->artisan('chat-filter:send-summaries')->assertSuccessful();
    $this->artisan('chat-filter:send-summaries')->assertSuccessful();

    expect(InboxMessage::where('user_id', $this->sender->id)->count())->toBe(1);
});

test('flagged player names never trigger a summary', function () {
    $this->actingAs($this->sender)->postJson('/moderation/check/username', ['userId' => $this->sender->id, 'username' => 'xX_nigger_Xx']);
    $this->travel(2)->hours();
    $this->artisan('chat-filter:send-summaries');

    expect(InboxMessage::count())->toBe(0);
});

test('the warning preset sends an inbox warning with the message masked', function () {
    chatAs($this->host, $this->sender, 'shut up you nigger');
    $entry = BadChatMessage::sole();

    handleEntry($entry, ['consequence' => 'warning'])->assertSessionHasNoErrors();

    $warning = InboxMessage::where('user_id', $this->sender->id)->sole();
    expect($warning->title)->toBe('Official warning')
        ->and($warning->body)->toContain('shut up you n*****')
        ->not->toContain('nigger')
        ->and($entry->fresh()->handled)->toBeTrue()
        ->and(ChatModerationAction::where('bad_chat_message_id', $entry->id)->sole()->action)->toBe('warning');

    $html = $this->actingAs($this->admin)->get('/admin/chat-filter?tab=all')->assertOk()->getContent();
    expect($html)->toContain('Warning sent')->toContain('inbox message sent');
});

test('a chat mute blocks every message until it ends and can be lifted early', function () {
    chatAs($this->host, $this->sender, 'kys');
    $entry = BadChatMessage::sole();

    handleEntry($entry, ['consequence' => 'chat-mute', 'mute_duration' => '1h'])->assertSessionHasNoErrors();

    $mute = ChatMute::sole();
    expect($mute->muted_until->diffInMinutes(now()->addHour(), true))->toBeLessThan(2)
        ->and(InboxMessage::where('user_id', $this->sender->id)->where('title', 'Chat restricted')->count())->toBe(1)
        ->and(chatAs($this->host, $this->sender, 'hello everyone'))->toBe('false')
        ->and(chatAs($this->host, $this->other, 'hello everyone'))->toBe('true')
        ->and(BadChatMessage::count())->toBe(1)
        ->and(MatchChatMessage::where('block_reason', MatchChatMessage::BLOCKED_MUTED)->count())->toBe(1);

    $this->travel(61)->minutes();
    expect(chatAs($this->host, $this->sender, 'hello again'))->toBe('true');
});

test('unmuting lets the player chat again', function () {
    chatAs($this->host, $this->sender, 'kys');
    handleEntry(BadChatMessage::sole(), ['consequence' => 'chat-mute', 'mute_duration' => '7d']);
    expect(chatAs($this->host, $this->sender, 'hi'))->toBe('false');

    $this->actingAs($this->admin)->post('/admin/chat-filter/unmute/'.ChatMute::sole()->id)->assertRedirect();

    expect(chatAs($this->host, $this->sender, 'hi'))->toBe('true')
        ->and(ChatMute::sole()->lifted_by)->toBe($this->admin->id)
        ->and(InboxMessage::where('title', 'Chat restriction lifted')->count())->toBe(1);
});

test('a custom mute end must be in the future', function () {
    chatAs($this->host, $this->sender, 'kys');

    handleEntry(BadChatMessage::sole(), ['consequence' => 'chat-mute', 'mute_duration' => 'custom', 'mute_until' => now()->subDay()->format('Y-m-d\TH:i')])
        ->assertSessionHasErrors('mute_until');

    expect(ChatMute::count())->toBe(0);
});

test('a temporary ban needs confirmation and lasts the chosen duration', function () {
    chatAs($this->host, $this->sender, 'kys');
    $entry = BadChatMessage::sole();
    $reason = "Chat: offensive language (match {$this->gameId})";

    handleEntry($entry, ['consequence' => 'temporary-ban', 'ban_duration' => '3d', 'ban_reason' => $reason])
        ->assertSessionHasErrors('confirm_ban');
    expect(Ban::count())->toBe(0);

    handleEntry($entry, ['consequence' => 'temporary-ban', 'ban_duration' => '3d', 'ban_reason' => $reason, 'confirm_ban' => '1'])
        ->assertSessionHasNoErrors();

    $ban = Ban::sole();
    expect($ban->user_id)->toBe($this->sender->id)
        ->and($ban->ban_reason)->toBe($reason)
        ->and($ban->end_date->diffInHours(now()->addDays(3), true))->toBeLessThan(1)
        ->and(ChatModerationAction::where('action', 'temporary-ban')->sole()->details['ban_id'])->toBe($ban->id)
        ->and(InboxMessage::count())->toBe(0);
});

test('a permanent ban does not end', function () {
    chatAs($this->host, $this->sender, 'kys');

    handleEntry(BadChatMessage::sole(), ['consequence' => 'permanent-ban', 'ban_reason' => 'Chat: offensive language', 'confirm_ban' => '1'])
        ->assertSessionHasNoErrors();

    expect(Ban::sole()->end_date->isAfter(Carbon::now()->addYears(99)))->toBeTrue();
});
