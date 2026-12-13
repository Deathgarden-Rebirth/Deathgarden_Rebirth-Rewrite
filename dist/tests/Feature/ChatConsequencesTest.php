<?php

use App\Enums\Game\Faction;
use App\Http\Middleware\AdminPermissionCheck;
use App\Models\Admin\BadChatMessage;
use App\Models\Admin\ChatFilterCase;
use App\Http\Controllers\Web\Admin\Tools\ChatMessageController;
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
    Schema::create('archived_player_progressions', function (Blueprint $table) {
        $table->id();
        $table->uuid('archived_game_id');
        $table->uuid('user_id');
        $table->boolean('has_quit')->default(false);
        $table->string('played_character')->nullable();
        $table->string('character_state')->nullable();
        $table->timestamps();
    });
    Schema::create('analytics_matches', function (Blueprint $table) {
        $table->uuid('id')->primary();
        $table->string('biome', 128)->nullable();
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
    (require database_path('migrations/2026_12_15_120000_create_chat_filter_cases_table.php'))->up();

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

function finishMatch(string $gameId): void
{
    Game::find($gameId)->archiveGame(Faction::None);
}

function handleCase(ChatFilterCase $case, array $input)
{
    return test()->actingAs(test()->admin)
        ->from('/admin/chat-filter')
        ->post('/admin/chat-filter/case/'.$case->id.'/handle', $input);
}

function senderCase(): ChatFilterCase
{
    return ChatFilterCase::where('user_id', test()->sender->id)->sole();
}

test('no case exists while the match is running', function () {
    chatAs($this->host, $this->sender, 'kys');

    expect(ChatFilterCase::count())->toBe(0)
        ->and(ChatMessageController::getNotificationText())->toBeNull()
        ->and(InboxMessage::count())->toBe(0);

    $html = $this->actingAs($this->admin)->get('/admin/chat-filter')->assertOk()->getContent();
    expect($html)->toContain('Nothing to handle.');
});

test('a finished match opens one case per player with its hits and sends one summary each, once', function () {
    chatAs($this->host, $this->sender, 'kys');
    chatAs($this->host, $this->sender, 'just kys');
    chatAs($this->host, $this->sender, 'you nigger');
    chatAs($this->host, $this->sender, 'gg wp');
    chatAs($this->host, $this->other, 'go die');
    chatAs($this->host, $this->host, 'hello');

    finishMatch($this->gameId);

    $case = senderCase();
    $terms = collect($case->terms)->keyBy('term');
    expect(ChatFilterCase::count())->toBe(2)
        ->and($case->hit_count)->toBe(3)
        ->and($case->category)->toBe('slur')
        ->and($case->categories)->toEqualCanonicalizing(['slur', 'insult'])
        ->and($terms['kys']['count'])->toBe(2)
        ->and($case->host_user_id)->toBe($this->host->id)
        ->and($case->opened_at)->not->toBeNull()
        ->and(BadChatMessage::where('case_id', $case->id)->count())->toBe(3);

    $senderInbox = InboxMessage::where('user_id', $this->sender->id)->sole();
    expect($senderInbox->title)->toBe('Chat filter notice')
        ->and($senderInbox->body)->toContain('k** (2x)')
        ->toContain('n*****')
        ->toContain('temporary suspensions')
        ->toContain('contact a moderator on the Deathgarden: Rebirth Discord.')
        ->toEndWith("\n\nThis is an automated message.\n\nThe Deathgarden: Rebirth Team")
        ->not->toContain('nigger')
        ->and(InboxMessage::where('user_id', $this->other->id)->count())->toBe(1)
        ->and(InboxMessage::where('user_id', $this->host->id)->count())->toBe(0);

    expect(app(ChatFilterSummaries::class)->sendForMatch($this->gameId))->toBe(0)
        ->and(ChatFilterCase::count())->toBe(2)
        ->and(InboxMessage::count())->toBe(2)
        ->and(ChatFilterSummary::count())->toBe(2)
        ->and(ChatMessageController::getNotificationText())->not->toBeNull();
});

test('the safety net opens cases of matches without chat for an hour, once', function () {
    chatAs($this->host, $this->sender, 'kys');

    $this->artisan('chat-filter:send-summaries')->assertSuccessful();
    expect(ChatFilterCase::count())->toBe(0);

    $this->travel(61)->minutes();
    $this->artisan('chat-filter:send-summaries')->assertSuccessful();
    $this->artisan('chat-filter:send-summaries')->assertSuccessful();

    expect(ChatFilterCase::count())->toBe(1)
        ->and(InboxMessage::where('user_id', $this->sender->id)->count())->toBe(1);
});

test('flagged player names stay single entries without a case or summary', function () {
    $this->actingAs($this->sender)->postJson('/moderation/check/username', ['userId' => $this->sender->id, 'username' => 'xX_nigger_Xx']);
    $this->travel(2)->hours();
    $this->artisan('chat-filter:send-summaries');

    expect(ChatFilterCase::count())->toBe(0)
        ->and(InboxMessage::count())->toBe(0);

    $html = $this->actingAs($this->admin)->get('/admin/chat-filter?tab=names')->assertOk()->getContent();
    expect($html)->toContain('Player name');
});

test('the alarm lists cases with their hits, worst first', function () {
    chatAs($this->host, $this->other, 'go die');
    chatAs($this->host, $this->sender, 'you nigger');
    chatAs($this->host, $this->sender, 'kys');
    finishMatch($this->gameId);

    $html = $this->actingAs($this->admin)->get('/admin/chat-filter')->assertOk()->getContent();

    expect($html)->toContain('Case #'.senderCase()->id)
        ->toContain('2 blocked messages')
        ->toContain('1 blocked message')
        ->toContain('Full chat')
        ->and(strpos($html, 'Case #'.senderCase()->id))
        ->toBeLessThan(strpos($html, 'Case #'.ChatFilterCase::where('user_id', $this->other->id)->sole()->id));

    $otherCase = ChatFilterCase::where('user_id', $this->other->id)->sole();
    $this->actingAs($this->admin)->get('/admin/chat-filter?category=insult&search=Other')->assertOk()
        ->assertSee('Case #'.$otherCase->id)
        ->assertDontSee('Case #'.senderCase()->id);
    $this->actingAs($this->admin)->get('/admin/chat-filter?category=slur')->assertOk()
        ->assertSee('Case #'.senderCase()->id)
        ->assertDontSee('Case #'.$otherCase->id);
});

test('a warning on a case sends exactly one inbox message summarising the case', function () {
    chatAs($this->host, $this->sender, 'kys');
    chatAs($this->host, $this->sender, 'kys again');
    chatAs($this->host, $this->sender, 'you nigger');
    finishMatch($this->gameId);
    $case = senderCase();

    handleCase($case, ['consequence' => 'warning'])->assertSessionHasNoErrors();

    $warnings = InboxMessage::where('user_id', $this->sender->id)->where('title', 'Official warning')->get();
    expect($warnings)->toHaveCount(1)
        ->and($warnings[0]->body)->toContain('k** (2x)')->toContain('n*****')->toContain('in the match on')
        ->toContain('temporary suspensions')->toContain('Discord.')->not->toContain('nigger')->not->toContain('http')
        ->toEndWith("\n\nThis is an automated message sent after a review by our moderation team.\n\nThe Deathgarden: Rebirth Team")
        ->and($case->fresh()->handled)->toBeTrue()
        ->and($case->fresh()->status)->toBe(ChatFilterCase::STATUS_HANDLED)
        ->and(BadChatMessage::where('case_id', $case->id)->where('handled', false)->count())->toBe(0)
        ->and(ChatModerationAction::where('chat_filter_case_id', $case->id)->sole()->action)->toBe('warning')
        ->and(ChatMessageController::getNotificationText())->toBeNull();

    $html = $this->actingAs($this->admin)->get('/admin/chat-filter?tab=handled')->assertOk()->getContent();
    expect($html)->toContain('Warning sent')->toContain('inbox message sent');

    $this->actingAs($this->admin)->post('/admin/chat-filter/case/'.$case->id.'/reopen')->assertRedirect();
    expect($case->fresh()->handled)->toBeFalse()
        ->and(ChatModerationAction::where('chat_filter_case_id', $case->id)->pluck('action')->all())->toBe(['warning', 'reopen']);
});

test('the mutes tab lists active mutes with an unmute button that works', function () {
    chatAs($this->host, $this->sender, 'kys');
    finishMatch($this->gameId);
    handleCase(senderCase(), ['consequence' => 'chat-mute', 'mute_duration' => '7d']);
    $mute = ChatMute::sole();

    $html = $this->actingAs($this->admin)->get('/admin/chat-filter?tab=mutes')->assertOk()->getContent();
    expect($html)->toContain('Sender')
        ->toContain('/admin/chat-filter/unmute/'.$mute->id)
        ->toContain('>Unmute</button>');

    $this->actingAs($this->admin)->post('/admin/chat-filter/unmute/'.$mute->id)->assertRedirect();

    expect(chatAs($this->host, $this->sender, 'hi'))->toBe('true');
    $this->actingAs($this->admin)->get('/admin/chat-filter?tab=mutes')->assertOk()->assertSee('Nobody is muted.');
});

test('a chat mute on a case mutes the player with one inbox message', function () {
    chatAs($this->host, $this->sender, 'kys');
    finishMatch($this->gameId);
    $before = InboxMessage::count();

    handleCase(senderCase(), ['consequence' => 'chat-mute', 'mute_duration' => '1h'])->assertSessionHasNoErrors();

    $mute = ChatMute::sole();
    $badBefore = BadChatMessage::count();
    expect($mute->muted_until->diffInMinutes(now()->addHour(), true))->toBeLessThan(2)
        ->and(InboxMessage::count() - $before)->toBe(1)
        ->and(InboxMessage::where('title', 'Chat restricted')->sole()->body)
        ->toContain('This is an automated message sent after a review by our moderation team.')
        ->and(chatAs($this->host, $this->sender, 'hello everyone'))->toBe('muted')
        // A muted player's profane message is still answered "muted" and raises no alarm
        ->and(chatAs($this->host, $this->sender, 'kys'))->toBe('muted')
        ->and(BadChatMessage::count())->toBe($badBefore)
        ->and(chatAs($this->host, $this->other, 'hello everyone'))->toBe('true')
        ->and(chatAs($this->host, $this->other, 'kys'))->toBe('false')
        ->and(MatchChatMessage::where('block_reason', MatchChatMessage::BLOCKED_MUTED)->count())->toBe(2);

    // Switch back for unpatched hosts
    config(['moderation.muted_response' => 'false']);
    expect(chatAs($this->host, $this->sender, 'hello everyone'))->toBe('false');
    config(['moderation.muted_response' => 'muted']);

    $this->travel(61)->minutes();
    expect(chatAs($this->host, $this->sender, 'hello again'))->toBe('true');
});

test('unmuting lets the player chat again', function () {
    chatAs($this->host, $this->sender, 'kys');
    finishMatch($this->gameId);
    handleCase(senderCase(), ['consequence' => 'chat-mute', 'mute_duration' => '7d']);
    expect(chatAs($this->host, $this->sender, 'hi'))->toBe('muted');

    $this->actingAs($this->admin)->post('/admin/chat-filter/unmute/'.ChatMute::sole()->id)->assertRedirect();

    expect(chatAs($this->host, $this->sender, 'hi'))->toBe('true')
        ->and(ChatMute::sole()->lifted_by)->toBe($this->admin->id)
        ->and(InboxMessage::where('title', 'Chat restriction lifted')->sole()->body)
        ->toEndWith("\n\nThis is an automated message sent after a review by our moderation team.\n\nThe Deathgarden: Rebirth Team");
});

test('a custom mute end must be in the future', function () {
    chatAs($this->host, $this->sender, 'kys');
    finishMatch($this->gameId);

    handleCase(senderCase(), ['consequence' => 'chat-mute', 'mute_duration' => 'custom', 'mute_until' => now()->subDay()->format('Y-m-d\TH:i')])
        ->assertSessionHasErrors('mute_until');

    expect(ChatMute::count())->toBe(0)
        ->and(senderCase()->handled)->toBeFalse();
});

test('a temporary ban on a case needs confirmation and lasts the chosen duration', function () {
    chatAs($this->host, $this->sender, 'kys');
    finishMatch($this->gameId);
    $case = senderCase();
    $reason = "Chat: offensive language (match {$this->gameId})";
    $before = InboxMessage::count();

    handleCase($case, ['consequence' => 'temporary-ban', 'ban_duration' => '3d', 'ban_reason' => $reason])
        ->assertSessionHasErrors('confirm_ban');
    expect(Ban::count())->toBe(0);

    handleCase($case, ['consequence' => 'temporary-ban', 'ban_duration' => '3d', 'ban_reason' => $reason, 'confirm_ban' => '1'])
        ->assertSessionHasNoErrors();

    $ban = Ban::sole();
    expect($ban->user_id)->toBe($this->sender->id)
        ->and($ban->ban_reason)->toBe($reason)
        ->and($ban->end_date->diffInHours(now()->addDays(3), true))->toBeLessThan(1)
        ->and(ChatModerationAction::where('chat_filter_case_id', $case->id)->sole()->details['ban_id'])->toBe($ban->id)
        ->and(InboxMessage::count())->toBe($before);
});

test('a permanent ban on a case does not end', function () {
    chatAs($this->host, $this->sender, 'kys');
    finishMatch($this->gameId);

    handleCase(senderCase(), ['consequence' => 'permanent-ban', 'ban_reason' => 'Chat: offensive language', 'confirm_ban' => '1'])
        ->assertSessionHasNoErrors();

    expect(Ban::sole()->end_date->isAfter(Carbon::now()->addYears(99)))->toBeTrue();
});

test('a false positive on a case can allowlist or disable single terms', function () {
    foreach ([
        '2026_12_13_120000_create_profanity_terms_table.php',
        '2026_12_13_180000_update_english_profanity_terms.php',
        '2026_12_14_120000_add_allow_collision_to_profanity_terms.php',
    ] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }
    ProfanityFilter::flushCache();

    chatAs($this->host, $this->sender, 'kys');
    chatAs($this->host, $this->sender, 'you idiot');
    finishMatch($this->gameId);
    $case = senderCase();
    $before = InboxMessage::count();

    handleCase($case, ['consequence' => 'false-positive', 'allow' => ['en|kys'], 'disable' => ['en|idiot*']])->assertSessionHasNoErrors();

    expect(\App\Models\Admin\ProfanityTerm::findEntry('kys', 'en')->category->value)->toBe('allow')
        ->and(\App\Models\Admin\ProfanityTerm::findEntry('idiot*', 'en')->is_active)->toBeFalse()
        ->and(app(ProfanityFilter::class)->check('you idiot')->blocked())->toBeFalse()
        ->and($case->fresh()->consequence)->toBe('false-positive')
        ->and(InboxMessage::count())->toBe($before);
});
