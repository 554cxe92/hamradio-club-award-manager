<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventUploader;
use App\Models\OperatorSession;
use App\Models\Qso;
use App\Models\QsoLog;
use Illuminate\Http\Request;

class CockpitController extends Controller
{
    /**
     * Serve the cockpit view matching the detected device type.
     * Desktop users are redirected back to the full dashboard.
     */
    public function index(Request $request)
    {
        $device = $request->attributes->get('device_type', 'desktop');

        if ($device === 'desktop') {
            return redirect()->route('dashboard.index');
        }

        $user    = $request->user();
        $profile = $user->profile;

        // Authorized events — only running ones matter for cockpit
        $authorizedEventIds = $user->isAdmin()
            ? Event::pluck('id')
            : EventUploader::where('user_id', $user->id)->pluck('event_id');

        $events = Event::whereIn('id', $authorizedEventIds)
            ->withCount(['operatorSessions as active_sessions_count' => fn ($q) => $q->whereNull('ended_at')])
            ->orderByDesc('start_date')
            ->get()
            ->map(function (Event $event) use ($user) {
                $now    = now();
                $status = 'planned';
                if ($now->between($event->start_date, $event->end_date)) {
                    $status = 'running';
                } elseif ($now->gt($event->end_date)) {
                    $status = 'ended';
                }

                return [
                    'id'           => $event->id,
                    'slug'         => $event->slug,
                    'callsign'     => $event->callsign,
                    'name'         => $event->name,
                    'status'       => $status,
                    'isOnAir'      => $event->active_sessions_count > 0,
                    'mySession'    => $user->activeSession()->where('event_id', $event->id)->first(),
                    'allowedModes' => $event->allowed_bands_modes ?? [],
                ];
            });

        // Active session with event relation
        $activeSession = $user->activeSession()->with('event')->first();

        // Recent QSOs from the current session (if active)
        $recentQsos = collect();
        if ($activeSession && $profile) {
            $recentQsos = Qso::whereHas('log', fn ($q) => $q
                    ->where('profile_id', $profile->id)
                    ->where('event_id', $activeSession->event_id))
                ->where('band', $activeSession->band)
                ->where('mode', $activeSession->mode)
                ->where('qso_date', '>=', $activeSession->started_at)
                ->orderByDesc('qso_date')
                ->limit($device === 'tablet' ? 30 : 20)
                ->get()
                ->map(fn ($q) => [
                    'id'   => $q->id,
                    'call' => $q->call,
                    'band' => $q->band,
                    'mode' => $q->mode,
                    'rst_sent' => $q->rst_sent,
                    'rst_rcvd' => $q->rst_rcvd,
                    'time' => $q->qso_date->format('H:i'),
                ]);
        }

        // Session QSO count
        $sessionQsoCount = 0;
        if ($activeSession && $profile) {
            $sessionQsoCount = Qso::whereHas('log', fn ($q) => $q
                    ->where('profile_id', $profile->id)
                    ->where('event_id', $activeSession->event_id))
                ->where('band', $activeSession->band)
                ->where('mode', $activeSession->mode)
                ->where('qso_date', '>=', $activeSession->started_at)
                ->count();
        }

        // Clean events array for Alpine.js (no Eloquent models, only needed fields)
        $eventsJs = $events->map(fn ($ev) => [
            'id'           => $ev['id'],
            'callsign'     => $ev['callsign'],
            'name'         => $ev['name'],
            'status'       => $ev['status'],
            'isOnAir'      => $ev['isOnAir'],
            'allowedModes' => $ev['allowedModes'] ?? [],
        ])->values();

        $view = $device === 'tablet' ? 'cockpit.tablet' : 'cockpit.phone';

        return view($view, [
            'events'          => $events,
            'eventsJs'        => $eventsJs,
            'activeSession'   => $activeSession,
            'allBands'        => SessionController::BANDS,
            'allModes'        => SessionController::MODES,
            'recentQsos'      => $recentQsos,
            'sessionQsoCount' => $sessionQsoCount,
        ]);
    }
}
