<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rejected_qsos', function (Blueprint $table) {
            $table->string('suggested_callsign', 32)->nullable()->after('reassignment_timestamp');
        });
    }

    public function down(): void
    {
        Schema::table('rejected_qsos', function (Blueprint $table) {
            $table->dropColumn('suggested_callsign');
        });
    }
};
