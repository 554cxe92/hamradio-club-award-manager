<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CleanupOrphanedDataSeeder extends Seeder
{
    public function run(): void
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
                
            $this->command->info("Deleted {$orphanedQsos} orphaned QSOs");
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
                
            $this->command->info("Deleted {$orphanedLogs} orphaned QSO logs");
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
                
            $this->command->info("Deleted {$orphanedSessions} orphaned operator sessions");
        }

        $this->command->info('Cleanup completed successfully');
    }
}