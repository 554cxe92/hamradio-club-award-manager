<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\OperatorSession;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\Event;
use App\Models\EventUploader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        // Auto-redirect mobile/tablet users to the cockpit only when not explicitly requested
        // This prevents the redirect when accessing /dashboard directly on desktop
        $device = $request->attributes->get('device_type');
        
        // Only redirect if the user is accessing the dashboard route directly (not via PWA)
        // and the device is mobile/tablet
        if (in_array($device, ['phone', 'tablet'], true) &&
            ! $request->query('device') &&
            $request->headers->get('X-Requested-With') !== 'XMLHttpRequest') {
            return redirect()->route('dashboard.cockpit');
        }

        $user    = $request->user();
        $profile = $user->profile;

        // 1. Get IDs of events the user is authorized to upload to
        $authorizedEventIds = $user->isAdmin() 
            ? Event::pluck('id') 
            : EventUploader::where('user_id', $user->id)->pluck('event_id');

        // 2. Fetch events with their active session counts and the user's active session
        //    Non-admin operators only see currently running events
        $eventsQuery = Event::whereIn('id', $authorizedEventIds)
            ->withCount(['operatorSessions as active_sessions_count' => function ($query) {
                $query->whereNull('ended_at');
            }]);

        if (!$user->isAdmin()) {
            $eventsQuery->where('start_date', '<=', now())
                        ->where('end_date', '>=', now());
        }

        // Batch: QSOs logged by this operator per event
        $qsoCountsByEvent = $profile
            ? Qso::join('qso_logs', 'qsos.log_id', '=', 'qso_logs.id')
                ->where('qso_logs.profile_id', $profile->id)
                ->select('qso_logs.event_id', DB::raw('COUNT(*) as total'))
                ->groupBy('qso_logs.event_id')
                ->pluck('total', 'event_id')
            : collect();

        // Batch: on-air seconds per event from completed sessions
        $sessionSecsByEvent = OperatorSession::where('user_id', $user->id)
            ->whereNotNull('ended_at')
            ->select('event_id', DB::raw('SUM(TIMESTAMPDIFF(SECOND, started_at, ended_at)) as total_seconds'))
            ->groupBy('event_id')
            ->pluck('total_seconds', 'event_id');

        $events = $eventsQuery->orderByDesc('start_date')
            ->get()
            ->map(function (Event $event) use ($user, $qsoCountsByEvent, $sessionSecsByEvent) {
                $now    = now();
                $status = 'planned';
                if ($now->between($event->start_date, $event->end_date)) {
                    $status = 'running';
                } elseif ($now->gt($event->end_date)) {
                    $status = 'ended';
                }

                $qsoCount = (int) ($qsoCountsByEvent->get($event->id, 0));
                $secs     = (int) ($sessionSecsByEvent->get($event->id, 0));

                return [
                    'id'           => $event->id,
                    'slug'         => $event->slug,
                    'callsign'     => $event->callsign,
                    'name'         => $event->name,
                    'status'       => $status,
                    'isOnAir'      => $event->active_sessions_count > 0,
                    'mySession'    => $user->activeSession()->where('event_id', $event->id)->first(),
                    'allowedModes' => $event->allowed_bands_modes ?? [],
                    'myQsoCount'   => $qsoCount,
                    'myQsoRate'    => ($secs > 0 && $qsoCount > 0)
                        ? round($qsoCount / ($secs / 3600), 1)
                        : null,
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

            foreach ($rawBands as $r) {
                $bandData[] = [
                    'name'  => $r->band ?? 'Unknown',
                    'count' => (int) $r->total,
                    'pct'   => $totalQsos > 0 ? (int) round($r->total / $totalQsos * 100) : 0,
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

        $totalSessionSeconds = $sessionSecsByEvent->sum();
        $qsoRate = ($totalSessionSeconds > 0 && $totalQsos > 0)
            ? round($totalQsos / ($totalSessionSeconds / 3600), 1)
            : null;

        return view('dashboard.index', compact(
            'events',
            'totalQsos', 'totalLogs', 'uniqueEntities',
            'modeData', 'bandData', 'agendaQsos',
            'recentLogs', 'qsoRate'
        ) + [
            'allBands' => SessionController::BANDS,
            'allModes' => SessionController::MODES,
            'activeSession' => $user->activeSession()->with('event')->first(),
        ]);
    }
}
