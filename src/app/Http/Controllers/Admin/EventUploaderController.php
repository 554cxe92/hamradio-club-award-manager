<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventUploader;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventUploaderController extends Controller
{
    public function index(Event $event): JsonResponse
    {
        $uploaders = EventUploader::where('event_id', $event->id)
            ->with('user.profile')
            ->get()
            ->map(fn($eu) => [
                'id'       => $eu->id,
                'user_id'  => $eu->user_id,
                'callsign' => $eu->user?->callsign(),
                'name'     => $eu->user?->name,
            ]);

        return response()->json($uploaders);
    }

    public function store(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate([
            'callsign' => ['required', 'string'],
        ]);

        $callsign = strtoupper(trim($data['callsign']));
        $user = User::whereHas('profile', fn($q) => $q->where('callsign', $callsign))->first();

        if (! $user) {
            return response()->json(['message' => "No user found with callsign {$callsign}."], 404);
        }

        $uploader = EventUploader::firstOrCreate([
            'event_id' => $event->id,
            'user_id'  => $user->id,
        ]);

        return response()->json([
            'id'       => $uploader->id,
            'user_id'  => $user->id,
            'callsign' => $callsign,
            'name'     => $user->name,
        ], 201);
    }

    public function destroy(EventUploader $uploader): JsonResponse
    {
        $uploader->delete();

        return response()->json(['ok' => true]);
    }
}
