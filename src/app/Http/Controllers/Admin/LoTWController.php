<?php

namespace App\Http\Controllers\Admin;

use App\Support\UserFacingError;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\LoTWService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class LoTWController extends Controller
{
    public function __construct(private LoTWService $lotw) {}

    /** POST /admin/events/{event}/lotw-cert */
    public function uploadCert(Request $request, Event $event): JsonResponse
    {
        $request->validate([
            'cert' => ['required', 'file', 'max:2048'],
        ]);

        $file = $request->file('cert');
        $ext  = strtolower($file->getClientOriginalExtension());
        if (!in_array($ext, ['p12', 'p12b'])) {
            return response()->json(['message' => 'Only .p12 certificate files are accepted.'], 422);
        }

        // Delete old cert if present
        if ($event->lotw_cert_path) {
            Storage::disk('uploads')->delete($event->lotw_cert_path);
        }

        $filename = 'lotw_cert_' . $event->id . '_' . time() . '.' . $ext;
        Storage::disk('uploads')->put($filename, file_get_contents($file->getRealPath()));

        $event->update(['lotw_cert_path' => $filename]);

        return response()->json(['cert_path' => $filename]);
    }

    /** DELETE /admin/events/{event}/lotw-cert */
    public function deleteCert(Event $event): JsonResponse
    {
        if ($event->lotw_cert_path) {
            Storage::disk('uploads')->delete($event->lotw_cert_path);
        }

        $event->update(['lotw_cert_path' => null]);

        return response()->json(['ok' => true]);
    }

    /** POST /admin/events/{event}/lotw-submit */
    public function submit(Event $event): JsonResponse
    {
        try {
            $result = $this->lotw->submit($event);
            return response()->json($result);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => UserFacingError::message($e, 'LoTW submission failed. See the application log.')], 422);
        }
    }
}
