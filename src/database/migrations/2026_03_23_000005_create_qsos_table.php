<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Individual QSO (contact) record parsed from an ADIF file
        Schema::create('qsos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('log_id')->constrained('qso_logs')->cascadeOnDelete();
            $table->string('call');                    // Contacted station callsign
            $table->string('band', 32)->nullable();    // e.g. "20m", "40m"
            $table->string('mode', 32)->nullable();    // e.g. "SSB", "FT8", "CW"
            $table->string('submode', 32)->nullable(); // e.g. "FT4" (submode of MFSK/DATA)
            $table->double('freq')->nullable();   // Frequency in MHz
            $table->dateTime('qso_date');
            $table->string('dxcc_entity')->nullable();
            $table->string('country')->nullable();
            $table->string('rst_sent')->nullable();
            $table->string('rst_rcvd')->nullable();
            $table->timestamps();

            $table->index('call');
            $table->index('log_id');
            $table->index(['band', 'mode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qsos');
    }
};
