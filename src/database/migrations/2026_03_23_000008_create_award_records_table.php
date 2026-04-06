<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Issued diploma/award — one per operator per event
        Schema::create('award_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('callsign');
            $table->unsignedInteger('award_no');   // Sequential number within the event (1, 2, 3…)
            $table->string('mode');                // 'CW' | 'Phone' | 'Digital' | 'Mixed'
            $table->timestamp('issued_at')->useCurrent();
            $table->string('pdf_path')->nullable();// Filename of generated PDF in uploads/

            $table->unique(['event_id', 'callsign']); // One award per operator per event
            $table->unique(['event_id', 'award_no']); // No duplicate numbers within an event
            $table->index('event_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('award_records');
    }
};
