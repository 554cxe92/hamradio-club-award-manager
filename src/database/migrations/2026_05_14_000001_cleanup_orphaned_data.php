<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Clean up orphaned QSOs (not associated with any event)
        $orphanedQsos = DB::table('qsos')
            ->leftJoin('qso_logs', 'qsos.log_id', '=', 'qso_logs.id')
            ->leftJoin('events', 'qso_logs.event_id', '=', 'events.id')
            ->whereNull('events.id')
            ->count();

        if ($orphanedQsos > 0) {
            DB::table('qsos')
                ->leftJoin('qso_logs', 'qsos.log_id', '=', 'qso_logs.id')
                ->leftJoin('events', 'qso_logs.event_id', '=', 'events.id')
                ->whereNull('events.id')
                ->delete();
        }

        // Clean up orphaned QSO logs (not associated with any event)
        $orphanedLogs = DB::table('qso_logs')
            ->leftJoin('events', 'qso_logs.event_id', '=', 'events.id')
            ->whereNull('events.id')
            ->count();

        if ($orphanedLogs > 0) {
            DB::table('qso_logs')
                ->leftJoin('events', 'qso_logs.event_id', '=', 'events.id')
                ->whereNull('events.id')
                ->delete();
        }

        // Clean up orphaned operator sessions (not associated with any event)
        $orphanedSessions = DB::table('operator_sessions')
            ->leftJoin('events', 'operator_sessions.event_id', '=', 'events.id')
            ->whereNull('events.id')
            ->count();

        if ($orphanedSessions > 0) {
            DB::table('operator_sessions')
                ->leftJoin('events', 'operator_sessions.event_id', '=', 'events.id')
                ->whereNull('events.id')
                ->delete();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // This migration is not reversible as it removes data
    }
};