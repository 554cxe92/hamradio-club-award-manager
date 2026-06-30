<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Allow separate QSO and SWL diplomas for the same callsign per event.
 * Adds award_type ('qso'|'swl', default 'qso') and updates the unique
 * constraint to include award_type.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('award_records', function (Blueprint $table) {
            $table->string('award_type')->default('qso')->after('mode');
            $table->dropUnique(['event_id', 'callsign', 'mode']);
            $table->unique(['event_id', 'callsign', 'mode', 'award_type']);
        });
    }

    public function down(): void
    {
        Schema::table('award_records', function (Blueprint $table) {
            $table->dropUnique(['event_id', 'callsign', 'mode', 'award_type']);
            $table->dropColumn('award_type');
            $table->unique(['event_id', 'callsign', 'mode']);
        });
    }
};
