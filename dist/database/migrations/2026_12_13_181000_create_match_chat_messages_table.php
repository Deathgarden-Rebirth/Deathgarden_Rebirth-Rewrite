<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every in-match chat message that went through moderation/check/chat, so the full chat of a match
     * stays available for moderation (the cache only keeps it for 30 minutes).
     */
    public function up(): void
    {
        Schema::create('match_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->uuid('match_id')->index();
            $table->uuid('user_id')->nullable()->index();
            $table->text('message');
            $table->boolean('blocked')->default(false);
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_chat_messages');
    }
};
