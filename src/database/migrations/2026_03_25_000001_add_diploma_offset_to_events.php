<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->float('diploma_offset_x')->nullable()->after('diploma_font_color'); // mm, added to every field x
            $table->float('diploma_offset_y')->nullable()->after('diploma_offset_x');  // mm, added to every field y
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['diploma_offset_x', 'diploma_offset_y']);
        });
    }
};
