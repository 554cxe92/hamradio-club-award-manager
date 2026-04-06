<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AwardRecord;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class AwardAdminController extends Controller
{
    public function index(Event $event): JsonResponse
    {
        $awards = AwardRecord::where('event_id', $event->id)
            ->orderBy('award_no')
            ->get();

        return response()->json($awards);
    }

    public function destroy(AwardRecord $award): JsonResponse
    {
        // Delete stored PDF if present
        if ($award->pdf_path && Storage::disk('uploads')->exists($award->pdf_path)) {
            Storage::disk('uploads')->delete($award->pdf_path);
        }

        $award->delete();

        return response()->json(['ok' => true]);
    }

    public function destroyPdf(AwardRecord $award): JsonResponse
    {
        if ($award->pdf_path && Storage::disk('uploads')->exists($award->pdf_path)) {
            Storage::disk('uploads')->delete($award->pdf_path);
        }

        $award->update(['pdf_path' => null]);

        return response()->json(['ok' => true]);
    }
}
