<?php

use App\Models\Admin\ChatFilterCase;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Chat Profanity Alarm cases: all blocked chat messages of one player in one match, opened when the match is over.
     * Existing chat flags are grouped into cases; player name flags stay single entries.
     */
    public function up(): void
    {
        Schema::create('chat_filter_cases', function (Blueprint $table) {
            $table->id();
            $table->uuid('match_id')->nullable();
            $table->uuid('user_id')->index();
            $table->uuid('host_user_id')->nullable();
            $table->string('status', 16)->default(ChatFilterCase::STATUS_OPEN);
            $table->boolean('handled')->default(false);
            $table->unsignedInteger('hit_count')->default(0);
            $table->string('category', 16)->nullable();
            $table->unsignedTinyInteger('severity')->default(0);
            $table->json('categories')->nullable();
            $table->json('terms')->nullable();
            $table->timestamp('first_hit_at')->nullable();
            $table->timestamp('last_hit_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->uuid('handled_by_id')->nullable();
            $table->string('consequence', 32)->nullable();
            $table->text('consequences')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->unique(['match_id', 'user_id']);
            $table->index(['handled', 'severity', 'hit_count']);
        });

        Schema::table('bad_chat_messages', function (Blueprint $table) {
            $table->unsignedBigInteger('case_id')->nullable()->after('id')->index();
        });

        Schema::table('chat_moderation_actions', function (Blueprint $table) {
            $table->unsignedBigInteger('chat_filter_case_id')->nullable()->after('id')->index();
        });

        $this->groupExistingFlags();
    }

    private function groupExistingFlags(): void
    {
        $rows = DB::table('bad_chat_messages')
            ->where('type', 'chat')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        // One case per match and player; chat flags without a match become one case each
        $groups = $rows->groupBy(fn ($row) => $row->match_id === null ? 'row-'.$row->id : $row->match_id.'|'.$row->user_id);

        foreach ($groups as $group) {
            $first = $group->first();
            $aggregate = ChatFilterCase::aggregate($group);
            $handled = $group->every(fn ($row) => (bool) $row->handled);
            $lastHandled = $group->filter(fn ($row) => (bool) $row->handled)->sortBy('updated_at')->last();

            $caseId = DB::table('chat_filter_cases')->insertGetId([
                'match_id' => $first->match_id,
                'user_id' => $first->user_id,
                'host_user_id' => $first->host_user_id,
                'status' => $handled ? ChatFilterCase::STATUS_HANDLED : ChatFilterCase::STATUS_OPEN,
                'handled' => $handled,
                'hit_count' => $aggregate['hit_count'],
                'category' => $aggregate['category'],
                'severity' => $aggregate['severity'],
                'categories' => json_encode($aggregate['categories']),
                'terms' => json_encode($aggregate['terms']),
                'first_hit_at' => $aggregate['first_hit_at'],
                'last_hit_at' => $aggregate['last_hit_at'],
                'opened_at' => $aggregate['last_hit_at'],
                'handled_by_id' => $lastHandled?->handled_by_id,
                'consequence' => $lastHandled?->consequence,
                'consequences' => $lastHandled?->consequences,
                'handled_at' => $handled ? $lastHandled?->updated_at : null,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);

            $ids = $group->pluck('id')->all();
            DB::table('bad_chat_messages')->whereIn('id', $ids)->update(['case_id' => $caseId]);
            DB::table('chat_moderation_actions')->whereIn('bad_chat_message_id', $ids)->update(['chat_filter_case_id' => $caseId]);
        }
    }

    public function down(): void
    {
        Schema::table('chat_moderation_actions', function (Blueprint $table) {
            $table->dropIndex(['chat_filter_case_id']);
            $table->dropColumn('chat_filter_case_id');
        });
        Schema::table('bad_chat_messages', function (Blueprint $table) {
            $table->dropIndex(['case_id']);
            $table->dropColumn('case_id');
        });
        Schema::dropIfExists('chat_filter_cases');
    }
};
