<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Dashboard\SessionController;
use App\Models\Event;
use App\Models\EventUploader;
use App\Models\OperatorSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EventController extends Controller
{
    public function show(string $slug): View
    {
        $event = Event::where('slug', $slug)->firstOrFail();

        $now     = now();
        $started = $event->start_date->lte($now);
        $ended   = $event->end_date->lt($now);
        $status  = $started && !$ended ? 'running' : ($ended ? 'ended' : 'planned');

        // ── Authorized uploader / operator check ─────────────────────────────
        $authorizedProfile = null;
        $canOperate        = false;
        $activeSession     = null;

        if (Auth::check()) {
            $user     = Auth::user();
            $uploader = EventUploader::where('event_id', $event->id)
                ->where('user_id', $user->id)
                ->first();

            if ($uploader && $user->profile) {
                $authorizedProfile = $user->profile;
            }

            $canOperate = $user->isAdmin() || $uploader !== null;

            if ($canOperate && $status === 'running') {
                $activeSession = OperatorSession::where('event_id', $event->id)
                    ->where('user_id', $user->id)
                    ->whereNull('ended_at')
                    ->first();
            }
        }

        // ── On-air session history (Gantt chart) ─────────────────────────────
        $sessionCollection = OperatorSession::where('event_id', $event->id)
            ->orderBy('started_at')
            ->get();

        $isOnAir = $sessionCollection->whereNull('ended_at')->isNotEmpty();

        $sessions = $sessionCollection->map(fn ($s) => [
            'callsign' => $s->operator_callsign,
            'band'     => $s->band,
            'mode'     => $s->mode,
            'start'    => $s->started_at->utc()->timestamp * 1000,
            'end'      => ($s->ended_at ?? now())->utc()->timestamp * 1000,
            'active'   => $s->ended_at === null,
        ]);

        // Live sessions for operator view (active sessions right now)
        $liveSessions = $sessionCollection->whereNull('ended_at')->values()->map(fn ($s) => [
            'callsign'   => $s->operator_callsign,
            'band'       => $s->band,
            'mode'       => $s->mode,
            'started_at' => $s->started_at->utc(),
        ]);

        return view('events.show', [
            'event'             => $event,
            'status'            => $status,
            'authorizedProfile' => $authorizedProfile,
            'conditions'        => $event->diploma_conditions ?? [],
            'canOperate'        => $canOperate,
            'activeSession'     => $activeSession,
            'allBands'          => SessionController::BANDS,
            'allModes'          => SessionController::MODES,
            'sessions'          => $sessions,
            'isOnAir'           => $isOnAir,
            'liveSessions'      => $liveSessions,
        ]);
    }
}
