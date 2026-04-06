<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qsos', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_qso_id')->nullable()->after('id');
            $table->foreign('parent_qso_id')->references('id')->on('qsos')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('qsos', function (Blueprint $table) {
            $table->dropForeign(['parent_qso_id']);
            $table->dropColumn('parent_qso_id');
        });
    }
};
