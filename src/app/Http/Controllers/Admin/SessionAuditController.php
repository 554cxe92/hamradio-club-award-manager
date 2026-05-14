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

    /**
     * List orphaned sessions (those with missing event or user references).
     */
    public function orphanedSessions(Request $request): JsonResponse
    {
        $query = OperatorSession::with(['event:id,callsign,name', 'user.profile:id,user_id,callsign'])
            ->whereNull('event_id')
            ->orWhereNull('user_id')
            ->orderByDesc('started_at');

        $sessions = $query->get()->map(fn($s) => $this->formatSession($s));
        
        return response()->json($sessions);
    }

    /**
     * List inactive sessions (ended more than 7 days ago).
     */
    public function inactiveSessions(Request $request): JsonResponse
    {
        $query = OperatorSession::with(['event:id,callsign,name', 'user.profile:id,user_id,callsign'])
            ->whereNotNull('ended_at')
            ->where('ended_at', '<', now()->subDays(7))
            ->orderByDesc('ended_at');

        $sessions = $query->get()->map(fn($s) => $this->formatSession($s));
        
        return response()->json($sessions);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer|exists:operator_sessions,id',
        ]);

        OperatorSession::whereIn('id', $validated['ids'])->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Assign orphaned sessions to a specific event and user.
     */
    public function assignOrphaned(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:operator_sessions,id',
            'event_id' => 'required|integer|exists:events,id',
            'user_id' => 'required|integer|exists:users,id',
        ]);

        $sessions = OperatorSession::whereIn('id', $validated['ids'])->get();
        
        foreach ($sessions as $session) {
            $session->update([
                'event_id' => $validated['event_id'],
                'user_id' => $validated['user_id']
            ]);
        }

        return response()->json(['ok' => true, 'updated' => count($sessions)]);
    }

    private function formatSession(OperatorSession $s): array
    {
        return [
            'id'             => $s->id,
            'event_id'       => $s->event_id,
            'user_id'        => $s->user_id,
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
