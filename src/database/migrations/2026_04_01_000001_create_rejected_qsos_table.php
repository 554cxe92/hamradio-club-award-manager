<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('rejected_qsos')) return;

        Schema::create('rejected_qsos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('call');
            $table->string('band', 32)->nullable();
            $table->string('mode', 32)->nullable();
            $table->string('submode', 32)->nullable();
            $table->double('freq')->nullable();
            $table->dateTime('qso_date');
            $table->string('rst_sent')->nullable();
            $table->string('rst_rcvd')->nullable();
            $table->string('reason', 50)->default('outside_session');
            $table->json('raw_fields')->nullable();
            $table->timestamps();

            $table->index('event_id');
            $table->index('user_id');
            $table->index('qso_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rejected_qsos');
    }
};
