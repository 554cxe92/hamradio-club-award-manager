<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('command', 200)->unique();
            $table->string('description', 200)->nullable();
            $table->enum('frequency', ['everyMinute', 'hourly', 'daily', 'weekly', 'custom'])->default('daily');
            $table->string('time_of_day', 5)->nullable();   // HH:MM
            $table->tinyInteger('weekly_day')->unsigned()->nullable(); // 0=Sun … 6=Sat
            $table->string('cron_expression', 100)->nullable();
            $table->boolean('without_overlapping')->default(true);
            $table->boolean('run_in_background')->default(true);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        // Seed the two existing hardcoded tasks
        DB::table('scheduled_tasks')->insert([
            [
                'command'             => 'dxcc:enrich --limit=500',
                'description'         => 'Enrich QSOs with missing DXCC data',
                'frequency'           => 'daily',
                'time_of_day'         => '00:00',
                'weekly_day'          => null,
                'cron_expression'     => null,
                'without_overlapping' => true,
                'run_in_background'   => true,
                'enabled'             => true,
                'created_at'          => now(),
                'updated_at'          => now(),
            ],
            [
                'command'             => 'dxcc:update',
                'description'         => 'Download latest CTY.dat and rebuild DXCC prefix table',
                'frequency'           => 'weekly',
                'time_of_day'         => '03:00',
                'weekly_day'          => 1, // Monday
                'cron_expression'     => null,
                'without_overlapping' => true,
                'run_in_background'   => true,
                'enabled'             => true,
                'created_at'          => now(),
                'updated_at'          => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_tasks');
    }
};
