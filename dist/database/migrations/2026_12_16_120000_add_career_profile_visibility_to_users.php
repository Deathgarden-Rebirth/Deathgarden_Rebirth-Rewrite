<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Career profiles are private until the player agrees on the website that others may view theirs.
     * career_profile_consented_at keeps when that consent was given (null while private).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('career_profile_public')->default(false)->index();
            $table->timestamp('career_profile_consented_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['career_profile_public']);
            $table->dropColumn(['career_profile_public', 'career_profile_consented_at']);
        });
    }
};
