<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\OperatorSession;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionAuditController extends Controller
{
    public function index(Event $event): JsonResponse
    {
        $sessions = OperatorSession::where('event_id', $event->id)
            ->orderByDesc('started_at')
            ->get()
            ->map(fn($s) => $this->formatSession($s));

        return response()->json($sessions);
    }

    /**
     * Multi-event sessions endpoint.
     * GET /admin/sessions?event_ids=1,2,3
     */
    public function indexAll(Request $request): JsonResponse
    {
        $ids = array_filter(explode(',', $request->query('event_ids', '')));

        $query = OperatorSession::with('event:id,callsign')
            ->orderByDesc('started_at');

        if (!empty($ids)) {
            $query->whereIn('event_id', $ids);
        }

        $sessions = $query->get()->map(fn($s) => $this->formatSession($s));

        return response()->json($sessions);
    }

    public function forceEnd(OperatorSession $session): JsonResponse
    {
        if ($session->isActive()) {
            $session->update(['ended_at' => now()->utc()]);
        }
        return response()->json(['ok' => true, 'ended_at' => $session->fresh()->ended_at?->utc()->toIso8601String()]);
    }

    public function inactiveSessions(Request $request): JsonResponse
    {
        $query = OperatorSession::with(['event:id,callsign,name', 'user.profile:id,user_id,callsign'])
            ->whereNotNull('ended_at')
            ->where('ended_at', '<', now()->subDays(7))
            ->orderByDesc('ended_at');

        $sessions = $query->get()->map(fn($s) => $this->formatSession($s));

        return response()->json($sessions);
    }

    private function formatSession(OperatorSession $s): array
    {
        return [
            'id'             => $s->id,
            'event_id'       => $s->event_id,
            'event_callsign' => $s->relationLoaded('event') ? $s->event?->callsign : null,
            'callsign'       => $s->operator_callsign,
            'band'           => $s->band,
            'mode'           => $s->mode,
            'started_at'     => $s->started_at->utc()->toIso8601String(),
            'started_at_ms'  => $s->started_at->utc()->timestamp * 1000,
            'ended_at'       => $s->ended_at?->utc()->toIso8601String(),
            'ended_at_ms'    => $s->ended_at ? $s->ended_at->utc()->timestamp * 1000 : null,
            'duration_s'     => $s->durationSeconds(),
            'active'         => $s->isActive(),
        ];
    }
}
