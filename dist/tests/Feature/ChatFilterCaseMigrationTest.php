<?php

use App\Models\Admin\ChatFilterCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
    DB::purge('sqlite');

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
        $table->uuid('match_id');
        $table->uuid('user_id')->nullable();
        $table->text('message');
        $table->boolean('blocked')->default(false);
        $table->timestamp('created_at')->useCurrent();
    });
    (require database_path('migrations/2026_12_14_150000_create_chat_consequence_tables.php'))->up();
});

function flagRow(array $values): int
{
    $match = fn (string $term, string $category, string $text) => ['term' => $term, 'category' => $category, 'language' => 'en', 'start' => 0, 'length' => mb_strlen($text), 'text' => $text];

    return DB::table('bad_chat_messages')->insertGetId($values + [
        'type' => 'chat',
        'host_user_id' => (string) Str::uuid(),
        'message' => 'kys',
        'category' => 'insult',
        'matches' => json_encode([$match('kys', 'insult', 'kys')]),
        'handled' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('existing chat flags are grouped into one case per match and player', function () {
    $player = (string) Str::uuid();
    $admin = (string) Str::uuid();
    $matchA = (string) Str::uuid();
    $matchB = (string) Str::uuid();

    // Match A: one handled and one open line -> open case
    $a1 = flagRow(['match_id' => $matchA, 'user_id' => $player, 'handled' => true, 'consequence' => 'warning', 'handled_by_id' => $admin, 'created_at' => now()->subHour()]);
    $a2 = flagRow(['match_id' => $matchA, 'user_id' => $player]);
    // Match B: both handled -> handled case with the latest consequence
    flagRow(['match_id' => $matchB, 'user_id' => $player, 'handled' => true, 'consequence' => 'warning', 'handled_by_id' => $admin, 'updated_at' => now()->subDay()]);
    flagRow(['match_id' => $matchB, 'user_id' => $player, 'handled' => true, 'consequence' => 'chat-mute', 'consequences' => 'Chat mute', 'handled_by_id' => $admin, 'updated_at' => now()]);
    // Player names stay single entries
    $name = flagRow(['match_id' => null, 'user_id' => $player, 'type' => 'username']);
    DB::table('chat_moderation_actions')->insert(['bad_chat_message_id' => $a1, 'user_id' => $player, 'action' => 'warning', 'created_at' => now()]);

    (require database_path('migrations/2026_12_15_120000_create_chat_filter_cases_table.php'))->up();

    $caseA = ChatFilterCase::where('match_id', $matchA)->sole();
    $caseB = ChatFilterCase::where('match_id', $matchB)->sole();

    expect(ChatFilterCase::count())->toBe(2)
        ->and($caseA->hit_count)->toBe(2)
        ->and($caseA->handled)->toBeFalse()
        ->and($caseA->status)->toBe(ChatFilterCase::STATUS_OPEN)
        ->and($caseA->terms[0]['count'])->toBe(2)
        ->and($caseA->categories)->toBe(['insult'])
        ->and(DB::table('bad_chat_messages')->whereIn('id', [$a1, $a2])->pluck('case_id')->unique()->all())->toBe([$caseA->id])
        ->and($caseB->handled)->toBeTrue()
        ->and($caseB->consequence)->toBe('chat-mute')
        ->and($caseB->handled_by_id)->toBe($admin)
        ->and(DB::table('bad_chat_messages')->where('id', $name)->value('case_id'))->toBeNull()
        ->and(DB::table('chat_moderation_actions')->value('chat_filter_case_id'))->toBe($caseA->id);
});
