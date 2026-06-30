<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventUploader;
use App\Models\OperatorSession;
use App\Models\Qso;
use App\Services\CallbookService;
use App\Services\DxccLookupService;
use App\Services\SwlMatchingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SessionController extends Controller
{
    public const BANDS = ['160m','80m','60m','40m','30m','20m','17m','15m','12m','10m','6m','2m','70cm','13cm'];
    public const MODES = ['CW','SSB','USB','LSB','FM','AM','FT8','FT4','RTTY','PSK31','DIGI'];

    /**
     * Start an on-air session.
     * Blocks if the same band+mode is already occupied by any operator.
     * Uses a transaction + lockForUpdate to prevent race conditions.
     */
    public function startSession(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'event_id'  => ['required', 'integer', 'exists:events,id'],
            'band'      => ['required', 'string', 'max:10'],
            'mode'      => ['required', 'string', 'max:20'],
        ]);

        $event   = Event::findOrFail($validated['event_id']);
        $eventId = $event->id;

        if (!$event->isActive()) {
            throw new \RuntimeException(__('app.session.errorEventNotActive'));
        }

        $this->checkAuthorized($user, $eventId);

        $band = strtolower(strtoupper($validated['band']));
        $mode = strtoupper($validated['mode']);

        try {
            DB::transaction(function () use ($user, $event, $eventId, $band, $mode) {
                // ── Auto-QRT ─────────────────────────────────────────────────
                // End ANY active session this user has (across all events)
                OperatorSession::where('user_id', $user->id)
                    ->whereNull('ended_at')
                    ->update(['ended_at' => now()->utc()]);

                // ── Band/Mode Conflict Check ─────────────────────────────────
                // Lock competing rows to prevent simultaneous starts on same freq
                $conflict = OperatorSession::where('event_id', $eventId)
                    ->where('band', $band)
                    ->where('mode', $mode)
                    ->whereNull('ended_at')
                    ->lockForUpdate()
                    ->exists();

                if ($conflict) {
                    throw new \RuntimeException(__('app.session.errorBandModeBusy', ['band' => $band, 'mode' => $mode]));
                }

                OperatorSession::create([
                    'event_id'           => $eventId,
                    'user_id'            => $user->id,
                    'operator_callsign'  => $user->callsign() ?? "User#{$user->id}",
                    'band'               => $band,
                    'mode'               => $mode,
                    'gridsquare'         => null,
                    'started_at'         => now()->utc(),
                ]);
            });
        } catch (\RuntimeException $e) {
            return back()->withErrors(['band' => $e->getMessage()]);
        }

        return redirect()->back()->with('success', __('app.session.started'));
    }

    /**
     * End the user's active session (QRT).
     */
    public function endSession(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'event_id'  => ['required', 'integer', 'exists:events,id'],
            'session_id' => ['required', 'integer'],
        ]);

        $session = OperatorSession::where('id', $validated['session_id'])
            ->where('user_id', $user->id)
            ->whereNull('ended_at')
            ->firstOrFail();

        $session->update(['ended_at' => now()->utc()]);

        return redirect()->back()->with('success', __('app.session.ended'));
    }

    /**
     * JSON endpoint: live operators for an event (for client-side polling).
     */
    public function liveOperators(Request $request, Event $event): JsonResponse
    {
        $sessions = OperatorSession::where('event_id', $event->id)
            ->whereNull('ended_at')
            ->orderBy('started_at')
            ->get()
            ->map(fn($s) => [
                'id'                => $s->id,
                'callsign'          => $s->operator_callsign,
                'band'              => $s->band,
                'mode'              => $s->mode,
                'started_at_utc'    => $s->started_at->utc()->toIso8601String(),
                'started_at_ms'     => $s->started_at->utc()->timestamp * 1000,
            ]);

        return response()->json($sessions);
    }

    /**
     * Validate whether a QSO timestamp/band/mode falls within a session for this user.
     * Accepts: { event_id, timestamp (ISO 8601 UTC), band, mode }
     * Returns: { valid: bool, session_id: int|null }
     */
    public function validateAdif(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'event_id'  => ['required', 'integer', 'exists:events,id'],
            'timestamp' => ['required', 'date'],
            'band'      => ['required', 'string', 'max:10'],
            'mode'      => ['required', 'string', 'max:20'],
        ]);

        $ts   = \Carbon\Carbon::parse($validated['timestamp'])->utc();
        $band = strtolower($validated['band']);
        $mode = strtoupper($validated['mode']);

        $session = OperatorSession::where('event_id', $validated['event_id'])
            ->where('user_id', $user->id)
            ->where('band', $band)
            ->where('mode', $mode)
            ->where('started_at', '<=', $ts)
            ->where(function ($q) use ($ts) {
                $q->whereNull('ended_at')->orWhere('ended_at', '>=', $ts);
            })
            ->first();

        return response()->json([
            'valid'      => $session !== null,
            'session_id' => $session?->id,
        ]);
    }

    public function storeQso(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user->profile) {
            return response()->json(['message' => 'Profile not found'], 403);
        }

        $validated = $request->validate([
            'event_id'   => 'required|integer|exists:events,id',
            'call'       => 'required|string|max:20|uppercase',
            'band'       => 'required|string|max:10',
            'mode'       => 'required|string|max:20',
            'rst_sent'   => 'nullable|string|max:10',
            'rst_rcvd'   => 'nullable|string|max:10',
            'qso_date'   => 'nullable|date',
            'gridsquare' => 'nullable|string|max:10',
        ]);

        $eventId = $validated['event_id'];
        $band    = strtolower($validated['band']);
        $mode    = strtoupper($validated['mode']);
        $qsoDate = !empty($validated['qso_date']) ? \Carbon\Carbon::parse($validated['qso_date'])->utc() : now()->utc();

        // 1. Verify user is on-air for this band/mode/event
        $session = OperatorSession::where('event_id', $eventId)
            ->where('user_id', $user->id)
            ->where('band', $band)
            ->where('mode', $mode)
            ->where('started_at', '<=', $qsoDate)
            ->where(function ($q) use ($qsoDate) {
                $q->whereNull('ended_at')->orWhere('ended_at', '>=', $qsoDate);
            })
            ->first();

        if (!$session) {
            return response()->json(['message' => 'No active session found for this band/mode. Please go On Air first.'], 422);
        }

        // 2. Find or create a Log entry for this session
        // (The system usually groups by ADIF upload, but for manual logging we can create one per session or daily)
        $log = \App\Models\QsoLog::firstOrCreate(
            [
                'event_id'   => $eventId,
                'profile_id' => $user->profile->id,
                'filename'   => 'Manual Mobile Log',
            ],
            [
                'storage_path' => 'manual',
                'uploaded_at'  => now(),
            ]
        );

        // 3. Create the QSO
        $call = strtoupper(trim($validated['call']));
        $qso = Qso::create([
            'log_id'     => $log->id,
            'call'       => $call,
            'band'       => $band,
            'mode'       => $mode,
            'rst_sent'   => $validated['rst_sent'] ?? '59',
            'rst_rcvd'   => $validated['rst_rcvd'] ?? '59',
            'qso_date'   => $qsoDate,
            'gridsquare' => strtoupper($validated['gridsquare'] ?? '') ?: null,
        ]);

        // 4. Enrich with DXCC data
        $dxcc = app(DxccLookupService::class)->lookup($call);
        if ($dxcc) {
            $qso->update([
                'dxcc'    => $dxcc['dxcc'],
                'country' => $dxcc['country'],
                'cont'    => $dxcc['cont'],
                'cqz'     => $dxcc['cqz'],
                'ituz'    => $dxcc['ituz'],
            ]);
        }

        // 5. Retro-match any pending rejected SWL entries for this QSO
        app(SwlMatchingService::class)->retroMatchForQso($qso, $eventId);

        return response()->json(['ok' => true, 'qso' => $qso]);
    }

    public function updateQso(Request $request, Qso $qso): JsonResponse
    {
        $user = $request->user();
        $qso->loadMissing('log');

        if (!$user->isAdmin() && $qso->log->profile_id !== $user->profile?->id) {
            abort(403);
        }

        $validated = $request->validate([
            'call'     => 'required|string|max:20|uppercase',
            'rst_sent' => 'nullable|string|max:10',
            'rst_rcvd' => 'nullable|string|max:10',
        ]);

        $newCall = strtoupper(trim($validated['call']));
        $callChanged = $newCall !== $qso->call;

        $qso->update([
            'call'     => $newCall,
            'rst_sent' => $validated['rst_sent'] ?? $qso->rst_sent,
            'rst_rcvd' => $validated['rst_rcvd'] ?? $qso->rst_rcvd,
        ]);

        // Re-enrich DXCC if callsign changed
        if ($callChanged) {
            $dxcc = app(DxccLookupService::class)->lookup($newCall);
            $qso->update([
                'dxcc'    => $dxcc['dxcc'] ?? null,
                'country' => $dxcc['country'] ?? null,
                'cont'    => $dxcc['cont'] ?? null,
                'cqz'     => $dxcc['cqz'] ?? null,
                'ituz'    => $dxcc['ituz'] ?? null,
            ]);
        }

        return response()->json(['ok' => true, 'qso' => $qso->fresh()]);
    }

    public function qrzLookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_id' => 'required|integer|exists:events,id',
            'call'     => 'required|string|max:20',
        ]);

        $event = Event::findOrFail($validated['event_id']);
        $this->checkAuthorized($request->user(), $event->id);

        $call    = strtoupper(trim($validated['call']));
        $qrzInfo = app(CallbookService::class)->lookupCallsign($event, $call);

        return response()->json([
            'name' => ($qrzInfo && ! empty($qrzInfo['name'])) ? $qrzInfo['name'] : null,
        ]);
    }

    /**
     * Generic callbook lookup using the configured callbook driver(s).
     * Unlike qrzLookup(), this does not require an event_id and uses
     * global credentials from config/services.php.
     *
     * GET /dashboard/callbook/lookup?call=HB9VC
     */
    public function callbookLookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'call' => 'required|string|max:20',
        ]);

        $call   = strtoupper(trim($validated['call']));
        $result = app(CallbookService::class)->lookup($call);

        if (! $result) {
            return response()->json(['found' => false, 'call' => $call]);
        }

        return response()->json([
            'found'      => true,
            'callsign'   => $result['callsign'],
            'name'       => $result['name'],
            'gridsquare' => $result['gridsquare'],
            'city'       => $result['city'],
            'state'      => $result['state'],
            'country'    => $result['country'],
            'email'      => $result['email'],
            'iota'       => $result['iota'],
            'qsl_via'    => $result['qsl_via'],
            'cqz'        => $result['cqz'],
            'ituz'       => $result['ituz'],
            'dxcc'       => $result['dxcc'],
            'source'     => $result['source'],
            'reduced'    => $result['reduced'] ?? false,
        ]);
    }

    public function qrzSearch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_id' => 'required|integer|exists:events,id',
            'call'     => 'required|string|max:20',
        ]);

        $event = Event::findOrFail($validated['event_id']);
        $this->checkAuthorized($request->user(), $event->id);

        $prefix = strtoupper(trim($validated['call']));

        // Use QRZ API for live suggestions
        $suggestions = app(CallbookService::class)->getSuggestions($event, $prefix);

        return response()->json(['suggestions' => $suggestions]);
    }

    private function checkAuthorized($user, int $eventId): void
    {
        if ($user->isAdmin()) {
            return;
        }
        $authorized = EventUploader::where('event_id', $eventId)
            ->where('user_id', $user->id)
            ->exists();
        if (!$authorized) {
            abort(403, __('app.planner.notAuthorized'));
        }
    }

    private function authorizedEvents($user)
    {
        if ($user->isAdmin()) {
            return Event::orderByDesc('start_date')->get(['id', 'callsign', 'name', 'start_date', 'end_date']);
        }
        $ids = EventUploader::where('user_id', $user->id)->pluck('event_id');
        return Event::whereIn('id', $ids)
            ->orderByDesc('start_date')
            ->get(['id', 'callsign', 'name', 'start_date', 'end_date']);
    }
}
