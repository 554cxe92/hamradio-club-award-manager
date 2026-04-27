<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rejected_qsos', function (Blueprint $table) {
            if (Schema::hasColumn('rejected_qsos', 'reassignment_timestamp')) {
                $table->dropColumn('reassignment_timestamp');
            }
            if (Schema::hasColumn('rejected_qsos', 'suggested_callsign')) {
                $table->dropColumn('suggested_callsign');
            }
        });
    }

    public function down(): void
    {
        Schema::table('rejected_qsos', function (Blueprint $table) {
            $table->timestamp('reassignment_timestamp')->nullable()->after('comment');
            $table->string('suggested_callsign', 32)->nullable()->after('reassignment_timestamp');
        });
    }
};
