<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Consequences of the Chat Profanity Alarm: chat mutes, the action history of flagged entries,
     * the post-match chat filter summaries sent to players, and why a stored match message was blocked.
     */
    public function up(): void
    {
        Schema::create('chat_mutes', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id')->index();
            $table->dateTime('muted_until')->index();
            $table->text('reason')->nullable();
            $table->uuid('created_by')->nullable();
            $table->unsignedBigInteger('bad_chat_message_id')->nullable();
            $table->dateTime('lifted_at')->nullable();
            $table->uuid('lifted_by')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_moderation_actions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bad_chat_message_id')->nullable()->index();
            $table->uuid('user_id')->index();
            $table->uuid('admin_id')->nullable();
            $table->string('action', 32);
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('chat_filter_summaries', function (Blueprint $table) {
            $table->id();
            $table->uuid('match_id');
            $table->uuid('user_id');
            $table->unsignedBigInteger('inbox_message_id')->nullable();
            $table->unsignedInteger('blocked_messages')->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['match_id', 'user_id']);
        });

        Schema::table('match_chat_messages', function (Blueprint $table) {
            $table->string('block_reason', 16)->nullable()->after('blocked');
        });
    }

    public function down(): void
    {
        Schema::table('match_chat_messages', function (Blueprint $table) {
            $table->dropColumn('block_reason');
        });
        Schema::dropIfExists('chat_filter_summaries');
        Schema::dropIfExists('chat_moderation_actions');
        Schema::dropIfExists('chat_mutes');
    }
};
