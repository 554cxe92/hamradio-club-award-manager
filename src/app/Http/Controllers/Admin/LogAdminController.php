<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Helpers\DxccHelper;
use App\Models\Event;
use App\Models\OperatorSession;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class LogAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = QsoLog::with(['profile', 'event:id,callsign,slug'])
            ->orderByDesc('uploaded_at');

        if ($request->filled('event_id')) {
            $query->where('event_id', $request->integer('event_id'));
        }

        $logs = $query->paginate(50);

        return response()->json($logs);
    }

    public function adminLogbook(Request $request): JsonResponse
    {
        $query = Qso::with(['log.profile', 'log.event:id,callsign,slug', 'swlEntries'])
            ->join('qso_logs', 'qsos.log_id', '=', 'qso_logs.id')
            ->orderByDesc('qso_date');

        if ($request->filled('event_id')) {
            $query->where('qso_logs.event_id', $request->integer('event_id'));
        }

        if ($request->filled('user_id')) {
            $query->where('qso_logs.profile_id', $request->integer('user_id'));
        }

        if ($request->filled('date_from')) {
            $query->where('qso_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('qso_date', '<=', $request->date_to);
        }

        if ($request->filled('band')) {
            $query->where('band', $request->band);
        }

        if ($request->filled('mode')) {
            $query->where('mode', $request->mode);
        }

        if ($request->filled('dxcc')) {
            $query->where('dxcc', $request->integer('dxcc'));
        }

        if ($request->filled('call')) {
            $search = '%' . strtoupper($request->call) . '%';
            $query->where(function ($q) use ($search) {
                $q->whereRaw('UPPER(qsos.call) LIKE ?', [$search])
                  ->orWhereExists(function ($sub) use ($search) {
                      $sub->selectRaw('1')
                          ->from('swl_entries')
                          ->whereColumn('swl_entries.qso_id', 'qsos.id')
                          ->whereRaw('UPPER(swl_entries.swl_call) LIKE ?', [$search]);
                  });
            });
        }

        $qsos = $query->select('qsos.*')
            ->paginate(100);

        $qsos->through(function ($qso) {
            return [
                'id'          => $qso->id,
                'call'        => $qso->call,
                'band'        => $qso->band,
                'mode'        => $qso->mode,
                'qso_date'    => $qso->qso_date,
                'event'       => $qso->log->event ?? null,
                'user'        => $qso->log->profile ?? null,
                'swl_entries' => $qso->swlEntries->map(fn($s) => [
                    'id'          => $s->id,
                    'swl_call'    => $s->swl_call,
                    'rst_rcvd'    => $s->rst_rcvd,
                    'swl_name'    => $s->swl_name,
                    'swl_qth'     => $s->swl_qth,
                    'swl_country' => $s->swl_country,
                ]),
            ];
        });

        return response()->json($qsos);
    }

    public function dxccCountries(Request $request): JsonResponse
    {
        // Return all available DXCC countries for autocomplete
        $entities = DxccHelper::allEntities();
        return response()->json($entities);
    }

    public function destroy(QsoLog $log): JsonResponse
    {
        // Delete associated ADIF file from storage
        if ($log->storage_path && Storage::disk('uploads')->exists($log->storage_path)) {
            Storage::disk('uploads')->delete($log->storage_path);
        }

        // QSOs deleted via cascade (foreign key)
        $log->delete();

        return response()->json(['ok' => true]);
    }

    public function stats(Event $event): JsonResponse
    {
        $logs = QsoLog::where('event_id', $event->id)
            ->with('profile')
            ->withCount('qsos')
            ->orderByDesc('uploaded_at')
            ->get()
            ->map(fn($l) => [
                'id'          => $l->id,
                'callsign'    => $l->profile?->callsign,
                'filename'    => $l->filename,
                'qso_count'   => $l->qsos_count,
                'uploaded_at' => $l->uploaded_at?->toIso8601String(),
            ]);

        return response()->json($logs);
    }

    public function bandModeStats(Request $request): JsonResponse
    {
        $qsoTable = (new Qso())->getTable();
        $logTable = (new QsoLog())->getTable();

        $query = Qso::from($qsoTable);

        if ($request->filled('event_id')) {
            $query->join($logTable, "{$qsoTable}.log_id", '=', "{$logTable}.id")
                ->where("{$logTable}.event_id", $request->integer('event_id'));
        }

        $qsos = $query->selectRaw("{$qsoTable}.band, {$qsoTable}.mode, count(*) as count")
            ->groupBy("{$qsoTable}.band", "{$qsoTable}.mode")
            ->orderBy("{$qsoTable}.band", 'asc')
            ->orderBy("{$qsoTable}.mode", 'asc')
            ->get();

        $bands = [];
        $modes = [];
        $totalQsos = 0;

        foreach ($qsos as $qso) {
            $band = strtoupper($qso->band ?? '');
            $mode = strtoupper($qso->mode ?? '');
            $count = $qso->count;

            $totalQsos += $count;

            if ($band !== '') {
                $bands[$band] = ($bands[$band] ?? 0) + $count;
            }
            if ($mode !== '') {
                $modes[$mode] = ($modes[$mode] ?? 0) + $count;
            }
        }

        // Return arrays of {label, count} for reliable Alpine.js x-for iteration
        $bandsArr = collect($bands)->map(fn($count, $label) => ['label' => $label, 'count' => $count])->values();
        $modesArr = collect($modes)->map(fn($count, $label) => ['label' => $label, 'count' => $count])->values();

        return response()->json([
            'bands' => $bandsArr,
            'modes' => $modesArr,
            'totalQsos' => $totalQsos,
        ]);
    }

    public function operatorStats(Request $request): JsonResponse
    {
        $qsoTable     = (new Qso())->getTable();
        $logTable     = (new QsoLog())->getTable();
        $profileTable = (new Profile())->getTable();
        $sessionTable = (new OperatorSession())->getTable();

        $eventId = $request->filled('event_id') ? $request->integer('event_id') : null;

        // Total QSO count per operator
        $query = Qso::from($qsoTable)
            ->join($logTable, "{$qsoTable}.log_id", '=', "{$logTable}.id")
            ->join($profileTable, "{$logTable}.profile_id", '=', "{$profileTable}.id");

        if ($eventId) {
            $query->where("{$logTable}.event_id", $eventId);
        }

        $stats = $query->selectRaw("{$profileTable}.callsign, {$profileTable}.user_id, count(*) as count")
            ->groupBy("{$profileTable}.callsign", "{$profileTable}.user_id")
            ->orderByDesc('count')
            ->get();

        // Session hours per operator (displayed in the table)
        $sessionQuery = OperatorSession::whereNotNull('ended_at');
        if ($eventId) {
            $sessionQuery->where('event_id', $eventId);
        }
        $sessionHours = $sessionQuery
            ->selectRaw('user_id, SUM(TIMESTAMPDIFF(SECOND, started_at, ended_at)) as total_seconds')
            ->groupBy('user_id')
            ->pluck('total_seconds', 'user_id');

        // Primary rate: per-session QSO count / session duration, averaged per operator.
        // Only sessions that contain at least one QSO within their time window contribute.
        // This correctly handles multiple non-contiguous sessions — the idle gap between
        // sessions is never included in the denominator.
        // Ghost sessions (operator registered but logged no QSOs inside the window)
        // are excluded by the HAVING clause so they cannot inflate the denominator.
        $perSessionQuery = OperatorSession::join($profileTable, "{$profileTable}.user_id", '=', "{$sessionTable}.user_id")
            ->join($logTable, "{$logTable}.profile_id", '=', "{$profileTable}.id")
            ->leftJoin($qsoTable, function ($join) use ($qsoTable, $logTable, $sessionTable) {
                $join->on("{$qsoTable}.log_id", '=', "{$logTable}.id")
                     ->whereColumn("{$qsoTable}.qso_date", '>=', "{$sessionTable}.started_at")
                     ->whereColumn("{$qsoTable}.qso_date", '<=', "{$sessionTable}.ended_at");
            })
            ->whereNotNull("{$sessionTable}.ended_at");

        if ($eventId) {
            $perSessionQuery
                ->where("{$sessionTable}.event_id", $eventId)
                ->where("{$logTable}.event_id", $eventId);
        }

        $perSessionStats = $perSessionQuery
            ->selectRaw("
                {$sessionTable}.user_id,
                {$sessionTable}.id AS session_id,
                COUNT(DISTINCT {$qsoTable}.id) AS session_qso_count,
                TIMESTAMPDIFF(SECOND, MIN({$qsoTable}.qso_date), MAX({$qsoTable}.qso_date)) AS qso_span_seconds
            ")
            ->groupBy("{$sessionTable}.id", "{$sessionTable}.user_id")
            ->having('session_qso_count', '>', 0)
            ->having('qso_span_seconds', '>', 0)
            ->get();

        $sessionRates = $perSessionStats
            ->groupBy('user_id')
            ->map(fn($sessions) => $sessions->avg(
                fn($s) => $s->session_qso_count / ($s->qso_span_seconds / 3600)
            ));

        // Fallback rate: per-ADIF-file span (MIN to MAX qso_date), averaged per operator.
        // Used only when no valid session-based rate exists for an operator — i.e. the
        // operator never registered on air, or all their sessions contained zero QSOs.
        $perFileQuery = QsoLog::join($qsoTable, "{$logTable}.id", '=', "{$qsoTable}.log_id")
            ->join($profileTable, "{$logTable}.profile_id", '=', "{$profileTable}.id");

        if ($eventId) {
            $perFileQuery->where("{$logTable}.event_id", $eventId);
        }

        $perFileStats = $perFileQuery
            ->selectRaw("
                {$profileTable}.user_id,
                COUNT({$qsoTable}.id) AS qso_count,
                TIMESTAMPDIFF(SECOND, MIN({$qsoTable}.qso_date), MAX({$qsoTable}.qso_date)) AS span_seconds
            ")
            ->groupBy("{$logTable}.id", "{$profileTable}.user_id")
            ->having('span_seconds', '>', 0)
            ->get();

        $fileRates = $perFileStats
            ->groupBy('user_id')
            ->map(fn($files) => $files->avg(fn($f) => $f->qso_count / ($f->span_seconds / 3600)));

        $result = $stats->map(function ($row) use ($sessionHours, $sessionRates, $fileRates) {
            $seconds = (int) ($sessionHours[$row->user_id] ?? 0);
            $rate    = $sessionRates[$row->user_id] ?? $fileRates[$row->user_id] ?? null;

            return [
                'callsign'      => $row->callsign,
                'count'         => $row->count,
                'session_hours' => round($seconds / 3600, 1),
                'qso_per_hour'  => $rate !== null ? round($rate, 1) : null,
            ];
        });

        return response()->json($result);
    }

    public function activityStats(Request $request): JsonResponse
    {
        $qsoTable = (new Qso())->getTable();
        $logTable = (new QsoLog())->getTable();

        $query = Qso::from($qsoTable);

        if ($request->filled('event_id')) {
            $query->join($logTable, "{$qsoTable}.log_id", '=', "{$logTable}.id")
                ->where("{$logTable}.event_id", $request->integer('event_id'));
        }

        // Hourly distribution (0-23 UTC)
        $hourly = $query->selectRaw("HOUR({$qsoTable}.qso_date) as hour, count(*) as count")
            ->groupByRaw("HOUR({$qsoTable}.qso_date)")
            ->orderBy('hour', 'asc')
            ->get();

        // Fill in missing hours with 0
        $byHour = $hourly->keyBy('hour');
        $stats = [];
        for ($h = 0; $h < 24; $h++) {
            $stats[] = [
                'hour'  => sprintf('%02d:00', $h),
                'count' => (int) ($byHour[$h]->count ?? 0),
            ];
        }

        return response()->json($stats);
    }
}
