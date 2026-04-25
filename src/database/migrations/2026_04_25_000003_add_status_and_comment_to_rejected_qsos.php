<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rejected_qsos', function (Blueprint $table) {
            $table->string('status', 20)->nullable()->after('reason');
            $table->text('comment')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('rejected_qsos', function (Blueprint $table) {
            $table->dropColumn(['status', 'comment']);
        });
    }
};
