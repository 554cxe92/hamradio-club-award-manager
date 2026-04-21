<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->unsignedSmallInteger('home_dxcc')->nullable()->after('qrz_last_sync_at');
            $table->string('home_continent', 2)->nullable()->after('home_dxcc');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['home_dxcc', 'home_continent']);
        });
    }
};
