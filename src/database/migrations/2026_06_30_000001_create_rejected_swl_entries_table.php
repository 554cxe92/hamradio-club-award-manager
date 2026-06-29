<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Drop legacy table from a previous migration that had the wrong schema
        Schema::dropIfExists('rejected_swl_entries');

        Schema::create('rejected_swl_entries', function (Blueprint $table) {
            $table->id();
            $table->string('swl_call');
            $table->string('swl_name')->nullable();
            $table->string('swl_qth')->nullable();
            $table->string('theircall');
            $table->string('band', 32)->nullable();
            $table->string('mode', 32)->nullable();
            $table->dateTime('qso_date');
            $table->string('rst_rcvd')->nullable();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('near_match_qso_id')->nullable();
            $table->foreign('near_match_qso_id')->references('id')->on('qsos')->nullOnDelete();
            $table->integer('near_match_time_diff_seconds')->nullable();
            $table->string('reject_reason', 20)->default('no_match');
            $table->timestamps();

            $table->index('swl_call');
            $table->index('event_id');
            $table->index('qso_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rejected_swl_entries');
    }
};
