<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Custom token table using SHA-256 hashed tokens (not plain tokens)
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash')->unique();  // SHA-256 hash of the token sent by email
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
    }
};
