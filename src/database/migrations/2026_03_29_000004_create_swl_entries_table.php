<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('swl_entries')) {
            return;
        }
        Schema::create('swl_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('qso_id')->constrained('qsos')->cascadeOnDelete();
            $table->string('swl_call',       30);
            $table->string('rst_rcvd',       10)->nullable();
            $table->string('swl_name',      120)->nullable();
            $table->string('swl_qth',       120)->nullable();
            $table->string('swl_gridsquare', 10)->nullable();
            $table->unsignedSmallInteger('swl_dxcc')->nullable();
            $table->string('swl_country',    60)->nullable();
            $table->timestamps();
        });

        // Migrate any existing SWL rows from the qsos table (only if the column exists)
        if (Schema::hasColumn('qsos', 'parent_qso_id')) {
            DB::table('qsos')
                ->whereNotNull('parent_qso_id')
                ->orderBy('id')
                ->each(function (object $row) {
                    DB::table('swl_entries')->insert([
                        'qso_id'     => $row->parent_qso_id,
                        'swl_call'   => $row->call,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ]);
                });

            DB::table('qsos')->whereNotNull('parent_qso_id')->delete();

            Schema::table('qsos', function (Blueprint $table) {
                $fkExists = DB::select("
                    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = 'qsos'
                      AND CONSTRAINT_NAME = 'qsos_parent_qso_id_foreign'
                      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
                    LIMIT 1
                ");
                if ($fkExists) {
                    $table->dropForeign(['parent_qso_id']);
                }
                $table->dropColumn('parent_qso_id');
            });
        }
    }

    public function down(): void
    {
        // Restore parent_qso_id (data is not restored — this is a destructive rollback)
        Schema::table('qsos', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_qso_id')->nullable()->after('id');
            $table->foreign('parent_qso_id')->references('id')->on('qsos')->cascadeOnDelete();
        });

        Schema::dropIfExists('swl_entries');
    }
};
