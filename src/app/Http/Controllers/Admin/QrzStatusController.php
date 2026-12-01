<?php

namespace App\Http\Controllers\Admin;

use App\Support\UserFacingError;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\QrzService;
use Illuminate\Http\JsonResponse;

class QrzStatusController extends Controller
{
    public function __construct(private QrzService $qrz) {}

    public function index()
    {
        $events = Event::with('logs')->get();
        return view('admin.qrz-status', compact('events'));
    }

    public function getEventStatus(Event $event): JsonResponse
    {
        try {
            $result = $this->qrz->submit($event);
            return response()->json($result);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => UserFacingError::message($e, 'QRZ submission failed. See the application log.')], 422);
        }
    }
}