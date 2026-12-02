<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Progression and metadata groups of the original Deathgarden client (GAME_CLIENT=og).
 * Unused (empty) on the Bloodharvest deployment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('og_progression_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('object_id', 64);
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('level')->default(1);
            $table->unsignedInteger('experience')->default(0);
            // Metadata exactly as the client sent it in updateMetadataGroup.
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'object_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('og_progression_groups');
    }
};
