<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventUploader;
use App\Services\AdifUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdifUploadController extends Controller
{
    public function __construct(private AdifUploadService $uploadService) {}

    public function show(Request $request): View
    {
        $user   = $request->user();
        $events = $this->authorizedEvents($user);

        return view('dashboard.upload', compact('events'));
    }

    /**
     * POST /dashboard/upload
     * Accepts multipart form, returns JSON (consumed by HTMX on the page).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $isAdmin = $user->isAdmin();

        try {
            $request->validate([
                'file'     => ['required', 'file', 'max:10240'],
                'event_id' => ['required', 'integer', 'exists:events,id'],
                'user_id'  => [
                    'nullable', 'integer', 'exists:users,id',
                    function ($attribute, $value, $fail) use ($isAdmin) {
                        if ($value && !$isAdmin) {
                            $fail('Only admins can upload on behalf of other users.');
                        }
                    },
                ],
            ], [
                'file.max' => 'File too large (max 10 MB).',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first()], 422);
        }

        // Check file extension manually (.adi / .adif are text/plain — mimes validator rejects them)
        $ext = strtolower($request->file('file')->getClientOriginalExtension());
        if (!in_array($ext, ['adi', 'adif'])) {
            return response()->json(['error' => 'Only .adi and .adif files are accepted.'], 422);
        }

        $eventId = (int) $request->input('event_id');
        $event   = Event::findOrFail($eventId);

        $targetUserId = $isAdmin && $request->filled('user_id')
            ? (int) $request->input('user_id')
            : $user->id;

        $targetUser = \App\Models\User::findOrFail($targetUserId);
        $profile = $targetUser->profile;

        if (!$profile) {
            return response()->json(['error' => 'Profile not found. Set your callsign first.'], 400);
        }

        // Check authorization
        $authorized = EventUploader::where('event_id', $eventId)
            ->where('user_id', $user->id)
            ->exists();

        if (!$isAdmin && !$authorized) {
            return response()->json(['error' => 'You are not authorized to upload logs for this event.'], 403);
        }

        $forceSetOperator = $isAdmin && $request->boolean('force_set_operator');

        try {
            $result = $this->uploadService->process(
                file:             $request->file('file'),
                event:            $event,
                targetProfile:    $profile,
                targetUserId:     $targetUser->id,
                forceSetOperator: $forceSetOperator,
            );

            return response()->json($result);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    /** Events this user is authorized to upload to. Admins see all events. */
    private function authorizedEvents($user): \Illuminate\Database\Eloquent\Collection
    {
        if ($user->isAdmin()) {
            return Event::orderByDesc('start_date')->get(['id', 'callsign', 'name', 'start_date', 'end_date']);
        }

        $uploadableIds = EventUploader::where('user_id', $user->id)->pluck('event_id');

        return Event::whereIn('id', $uploadableIds)
            ->orderByDesc('start_date')
            ->get(['id', 'callsign', 'name', 'start_date', 'end_date']);
    }
}
