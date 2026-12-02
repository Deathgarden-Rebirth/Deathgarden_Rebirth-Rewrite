<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Challenge progress of the original Deathgarden client, written through its
 * get/save/complete/reset/claimChallengeRewards calls (GAME_CLIENT=og only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('og_challenge_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            // Challenge id exactly as the client sends it (hex guid or prefixed timed challenge id).
            $table->string('challenge_id', 128);
            $table->unsignedInteger('value')->default(0);
            $table->boolean('completed')->default(false);
            $table->boolean('rewards_claimed')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'challenge_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('og_challenge_progress');
    }
};
