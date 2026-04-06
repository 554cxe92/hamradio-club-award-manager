<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('operator_sessions', 'gridsquare')) {
            Schema::table('operator_sessions', function (Blueprint $table) {
                $table->string('gridsquare', 10)->nullable()->after('mode');
                $table->index(['gridsquare'], 'idx_sessions_gridsquare');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('operator_sessions', 'gridsquare')) {
            Schema::table('operator_sessions', function (Blueprint $table) {
                $table->dropIndex('idx_sessions_gridsquare');
                $table->dropColumn('gridsquare');
            });
        }
    }
};
