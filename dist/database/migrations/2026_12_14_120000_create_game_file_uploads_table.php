<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Resumable pak uploads from the file manager, while their chunks are still arriving.
     */
    public function up(): void
    {
        Schema::create('game_file_uploads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            // Identifies the same local file across page reloads, so its upload can be resumed
            $table->string('fingerprint', 64);
            $table->tinyInteger('patchline');
            $table->string('filename');
            $table->unsignedBigInteger('size');
            $table->unsignedBigInteger('received')->default(0);
            // Serialized SHA-256 context of the first `received` bytes, so finishing doesn't re-read the file
            $table->text('hash_state')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_file_uploads');
    }
};
