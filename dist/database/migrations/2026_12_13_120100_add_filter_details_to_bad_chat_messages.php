<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the new chat filter found: chat messages and flagged player names, the matched entries
     * and the consequence preset picked when handling it.
     */
    public function up(): void
    {
        Schema::table('bad_chat_messages', function (Blueprint $table) {
            $table->string('type', 16)->default('chat')->after('match_id');
            $table->string('category', 16)->nullable()->after('message');
            $table->json('matches')->nullable()->after('category');
            $table->string('language', 16)->nullable()->after('matches');
            $table->string('consequence', 32)->nullable()->after('consequences');

            $table->index(['handled', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('bad_chat_messages', function (Blueprint $table) {
            $table->dropIndex(['handled', 'created_at']);
            $table->dropColumn(['type', 'category', 'matches', 'language', 'consequence']);
        });
    }
};
