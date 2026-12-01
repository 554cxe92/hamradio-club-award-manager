<?php

namespace App\Http\Controllers\Admin;

use App\Support\UserFacingError;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\EventTestRunService;
use Illuminate\Http\JsonResponse;

class EventTestController extends Controller
{
    public function __construct(private EventTestRunService $runner) {}

    public function __invoke(Event $event): JsonResponse
    {
        if (config('app.mode') === 'PROD') {
            abort(403, 'Event test runner is only available in TEST mode.');
        }

        try {
            return response()->json($this->runner->run($event));
        } catch (\Throwable $e) {
            return response()->json([
                'message' => UserFacingError::message($e, 'Event test run failed. See the application log.'),
            ], 422);
        }
    }
}
