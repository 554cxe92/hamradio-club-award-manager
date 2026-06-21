<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\OperatorSession;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\Event;
use App\Models\EventUploader;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        $user = $request->user();

        // Admin can view any operator's dashboard via ?user_id=X
        $viewedUser   = $user;
        $viewingOther = false;
        if ($user->isAdmin() && $request->filled('user_id')) {
            $viewedUser   = User::with('profile')->findOrFail($request->integer('user_id'));
            $viewingOther = true;
        }

        // Auto-redirect mobile/tablet to cockpit only when viewing own dashboard
        $device = $request->attributes->get('device_type');
        if (!$viewingOther &&
            in_array($device, ['phone', 'tablet'], true) &&
            ! $request->query('device') &&
            $request->headers->get('X-Requested-With') !== 'XMLHttpRequest') {
            return redirect()->route('dashboard.cockpit');
        }

        $profile = $viewedUser->profile;

        // 1. Get IDs of events the viewed user is authorized to upload to
        $authorizedEventIds = $viewedUser->isAdmin()
            ? Event::pluck('id')
            : EventUploader::where('user_id', $viewedUser->id)->pluck('event_id');

        // 2. Fetch events with active session counts
        //    Non-admin operators only see currently running events
        $eventsQuery = Event::whereIn('id', $authorizedEventIds)
            ->withCount(['operatorSessions as active_sessions_count' => function ($query) {
                $query->whereNull('ended_at');
            }]);

        if (!$viewedUser->isAdmin()) {
            $eventsQuery->where('start_date', '<=', now())
                        ->where('end_date', '>=', now());
        }

        // Batch: QSOs logged by the viewed operator per event
        $qsoCountsByEvent = $profile
            ? Qso::join('qso_logs', 'qsos.log_id', '=', 'qso_logs.id')
                ->where('qso_logs.profile_id', $profile->id)
                ->select('qso_logs.event_id', DB::raw('COUNT(*) as total'))
                ->groupBy('qso_logs.event_id')
                ->pluck('total', 'event_id')
            : collect();

        // Batch: total QSOs per event across all operators (progress bar denominator)
        $eventTotalsByEvent = Qso::join('qso_logs', 'qsos.log_id', '=', 'qso_logs.id')
            ->whereIn('qso_logs.event_id', $authorizedEventIds)
            ->select('qso_logs.event_id', DB::raw('COUNT(*) as total'))
            ->groupBy('qso_logs.event_id')
            ->pluck('total', 'event_id');

        // Batch: on-air seconds per event from completed sessions
        $sessionSecsByEvent = OperatorSession::where('user_id', $viewedUser->id)
            ->whereNotNull('ended_at')
            ->select('event_id', DB::raw('SUM(TIMESTAMPDIFF(SECOND, started_at, ended_at)) as total_seconds'))
            ->groupBy('event_id')
            ->pluck('total_seconds', 'event_id');

        // Batch: session-based QSO rate
        $perSessionStats = $profile
            ? OperatorSession::join('qso_logs', function ($join) use ($profile) {
                    $join->on('qso_logs.event_id', '=', 'operator_sessions.event_id')
                         ->where('qso_logs.profile_id', '=', $profile->id);
                })
                ->leftJoin('qsos', function ($join) {
                    $join->on('qsos.log_id', '=', 'qso_logs.id')
                         ->whereColumn('qsos.qso_date', '>=', 'operator_sessions.started_at')
                         ->whereColumn('qsos.qso_date', '<=', 'operator_sessions.ended_at');
                })
                ->where('operator_sessions.user_id', $viewedUser->id)
                ->whereNotNull('operator_sessions.ended_at')
                ->selectRaw('operator_sessions.event_id, operator_sessions.id as session_id,
                             COUNT(DISTINCT qsos.id) as session_qso_count,
                             TIMESTAMPDIFF(SECOND, MIN(qsos.qso_date), MAX(qsos.qso_date)) as qso_span_seconds')
                ->groupBy('operator_sessions.id', 'operator_sessions.event_id')
                ->having('session_qso_count', '>', 0)
                ->having('qso_span_seconds', '>', 0)
                ->get()
            : collect();

        $sessionRatesByEvent = $perSessionStats
            ->groupBy('event_id')
            ->map(fn($rows) => $rows->avg(fn($r) => $r->session_qso_count / ($r->qso_span_seconds / 3600)));

        // Fallback: per-ADIF-file span when no valid session-based rate exists
        $fileRatesByEvent = $profile
            ? QsoLog::join('qsos', 'qso_logs.id', '=', 'qsos.log_id')
                ->where('qso_logs.profile_id', $profile->id)
                ->selectRaw('qso_logs.event_id,
                             COUNT(qsos.id) as qso_count,
                             TIMESTAMPDIFF(SECOND, MIN(qsos.qso_date), MAX(qsos.qso_date)) as span_seconds')
                ->groupBy('qso_logs.id', 'qso_logs.event_id')
                ->having('span_seconds', '>', 0)
                ->get()
                ->groupBy('event_id')
                ->map(fn($rows) => $rows->avg(fn($r) => $r->qso_count / ($r->span_seconds / 3600)))
            : collect();

        $events = $eventsQuery->orderByDesc('start_date')
            ->get()
            ->map(function (Event $event) use ($user, $viewingOther, $qsoCountsByEvent, $eventTotalsByEvent, $sessionSecsByEvent, $sessionRatesByEvent, $fileRatesByEvent) {
                $now    = now();
                $status = 'planned';
                if ($now->between($event->start_date, $event->end_date)) {
                    $status = 'running';
                } elseif ($now->gt($event->end_date)) {
                    $status = 'ended';
                }

                $qsoCount   = (int) ($qsoCountsByEvent->get($event->id, 0));
                $eventTotal = (int) ($eventTotalsByEvent->get($event->id, 0));
                $secs       = (int) ($sessionSecsByEvent->get($event->id, 0));
                $rate       = $sessionRatesByEvent->get($event->id) ?? $fileRatesByEvent->get($event->id) ?? null;

                return [
                    'id'              => $event->id,
                    'slug'            => $event->slug,
                    'callsign'        => $event->callsign,
                    'name'            => $event->name,
                    'status'          => $status,
                    'isOnAir'         => $event->active_sessions_count > 0,
                    'mySession'       => $viewingOther ? null : $user->activeSession()->where('event_id', $event->id)->first(),
                    'allowedModes'    => $event->allowed_bands_modes ?? [],
                    'myQsoCount'      => $qsoCount,
                    'eventTotalQsos'  => $eventTotal,
                    'mySessionHours'  => $secs > 0 ? round($secs / 3600, 1) : null,
                    'myQsoRate'       => $rate !== null ? round($rate, 1) : null,
                ];
            });

        $totalQsos      = 0;
        $totalLogs      = 0;
        $uniqueEntities = 0;
        $modeData       = [];
        $bandData       = [];
        $agendaQsos     = [];
        $recentLogs     = collect();

        if ($profile) {
            $base = fn($q) => $q->where('profile_id', $profile->id);

            $totalQsos = Qso::whereHas('log', $base)->count();
            $totalLogs = QsoLog::where('profile_id', $profile->id)->count();

            $uniqueEntities = Qso::whereHas('log', $base)
                ->whereNotNull('dxcc')
                ->distinct('dxcc')
                ->count('dxcc');

            $rawModes = Qso::whereHas('log', $base)
                ->selectRaw('mode, COUNT(*) as total')
                ->groupBy('mode')
                ->orderByDesc('total')
                ->get();

            $rawBands = Qso::whereHas('log', $base)
                ->selectRaw('band, COUNT(*) as total')
                ->groupBy('band')
                ->orderByDesc('total')
                ->get();

            foreach ($rawModes as $r) {
                $modeData[] = [
                    'name'  => $r->mode ?? 'Unknown',
                    'count' => (int) $r->total,
                    'pct'   => $totalQsos > 0 ? (int) round($r->total / $totalQsos * 100) : 0,
                ];
            }

            $bandMap = [];
            foreach ($rawBands as $r) {
                $key = strtolower(trim($r->band ?? ''));
                $bandMap[$key ?: 'unknown'] = ($bandMap[$key ?: 'unknown'] ?? 0) + (int) $r->total;
            }
            arsort($bandMap);
            foreach ($bandMap as $name => $count) {
                $bandData[] = [
                    'name'  => $name,
                    'count' => $count,
                    'pct'   => $totalQsos > 0 ? (int) round($count / $totalQsos * 100) : 0,
                ];
            }

            $agendaQsos = Qso::whereHas('log', $base)
                ->select('qso_date', 'band', 'mode')
                ->orderBy('qso_date')
                ->get()
                ->map(fn($q) => [
                    'qsoDate' => $q->qso_date->toIso8601String(),
                    'band'    => $q->band,
                    'mode'    => $q->mode,
                ])
                ->toArray();

            $recentLogs = QsoLog::with('event:id,callsign')
                ->withCount('qsos')
                ->where('profile_id', $profile->id)
                ->orderByDesc('uploaded_at')
                ->limit(5)
                ->get();
        }

        $allOperators = $user->isAdmin()
            ? User::with('profile')->whereHas('profile')->orderBy('id')->get()
            : collect();

        return view('dashboard.index', compact(
            'events',
            'totalQsos', 'totalLogs', 'uniqueEntities',
            'modeData', 'bandData', 'agendaQsos',
            'recentLogs', 'viewedUser', 'viewingOther', 'allOperators'
        ) + [
            'allBands'      => SessionController::BANDS,
            'allModes'      => SessionController::MODES,
            'activeSession' => $viewingOther ? null : $user->activeSession()->with('event')->first(),
        ]);
    }
}
