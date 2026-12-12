<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Last richPresence heartbeat per player (the game sends one about every 30 seconds while it runs).
     */
    public function up(): void
    {
        Schema::create('player_presences', function (Blueprint $table) {
            $table->uuid('user_id')->primary();
            $table->string('game_state', 32)->nullable();
            $table->string('game_version', 32)->nullable();
            $table->timestamp('last_seen_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_presences');
    }
};
