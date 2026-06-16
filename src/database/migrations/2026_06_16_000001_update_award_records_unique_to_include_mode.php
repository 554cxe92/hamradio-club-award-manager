<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Allow multiple diplomas per callsign per event — one per mode category.
 * Changes the unique constraint from (event_id, callsign) to (event_id, callsign, mode).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('award_records', function (Blueprint $table) {
            $table->dropUnique(['event_id', 'callsign']);
            $table->unique(['event_id', 'callsign', 'mode']);
        });
    }

    public function down(): void
    {
        Schema::table('award_records', function (Blueprint $table) {
            $table->dropUnique(['event_id', 'callsign', 'mode']);
            $table->unique(['event_id', 'callsign']);
        });
    }
};
