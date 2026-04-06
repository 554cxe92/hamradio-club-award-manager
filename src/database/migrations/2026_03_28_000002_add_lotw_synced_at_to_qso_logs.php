<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qso_logs', function (Blueprint $table) {
            $table->timestamp('lotw_synced_at')->nullable()->after('uploaded_at');
        });
    }

    public function down(): void
    {
        Schema::table('qso_logs', function (Blueprint $table) {
            $table->dropColumn('lotw_synced_at');
        });
    }
};
