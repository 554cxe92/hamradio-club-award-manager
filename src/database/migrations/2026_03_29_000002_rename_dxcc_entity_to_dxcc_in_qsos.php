<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qsos', function (Blueprint $table) {
            $table->renameColumn('dxcc_entity', 'dxcc');
        });
    }

    public function down(): void
    {
        Schema::table('qsos', function (Blueprint $table) {
            $table->renameColumn('dxcc', 'dxcc_entity');
        });
    }
};
