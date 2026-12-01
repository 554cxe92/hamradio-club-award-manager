<?php

namespace App\Http\Controllers\Admin;

use App\Support\UserFacingError;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\QrzService;
use Illuminate\Http\JsonResponse;

class QrzController extends Controller
{
    public function __construct(private QrzService $qrz) {}

    /** POST /admin/events/{event}/qrz-submit */
    public function submit(Event $event): JsonResponse
    {
        try {
            $result = $this->qrz->submit($event);
            return response()->json($result);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => UserFacingError::message($e, 'QRZ submission failed. See the application log.')], 422);
        }
    }
}
