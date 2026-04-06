<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operator_sessions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('event_id')
                  ->constrained('events')
                  ->cascadeOnDelete();

            $table->foreignId('user_id')
                  ->constrained('users')
                  ->cascadeOnDelete();

            $table->string('operator_callsign', 20);
            $table->string('band', 10);
            $table->string('mode', 20);
            $table->string('gridsquare', 10)->nullable();

            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('ended_at')->nullable();

            $table->timestamps();

            // Fast lookup for overlap checks and ADIF validation
            $table->index(['started_at', 'ended_at', 'band', 'mode'], 'idx_sessions_time_band_mode');
            $table->index(['event_id', 'ended_at'], 'idx_sessions_event_active');
            $table->index(['user_id', 'ended_at'], 'idx_sessions_user_active');
            $table->index(['gridsquare'], 'idx_sessions_gridsquare');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operator_sessions');
    }
};
