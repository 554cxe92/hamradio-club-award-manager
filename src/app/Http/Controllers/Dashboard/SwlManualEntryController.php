<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\SwlMatchingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class SwlManualEntryController extends Controller
{
    public function show(): View
    {
        $events = Event::orderByDesc('start_date')->get(['id', 'callsign', 'name', 'start_date']);
        return view('dashboard.swl-entry', compact('events'));
    }

    public function store(Request $request, SwlMatchingService $matcher): JsonResponse
    {
        $request->validate([
            'event_id'         => 'nullable|integer|exists:events,id',
            'rows'             => 'required|array|min:1|max:200',
            'rows.*.theircall' => 'required|string|max:30',
            'rows.*.band'      => 'required|string|max:10',
            'rows.*.mode'      => 'required|string|max:20',
            'rows.*.date'      => 'required|date_format:Y-m-d',
            'rows.*.time'      => 'required|date_format:H:i',
            'rows.*.swl_call'  => 'required|string|max:30',
            'rows.*.rst_rcvd'  => 'nullable|string|max:10',
            'rows.*.swl_name'  => 'nullable|string|max:120',
            'rows.*.swl_qth'   => 'nullable|string|max:120',
        ]);

        $eventId = $request->filled('event_id') ? $request->integer('event_id') : null;
        $results = [];
        $matched = $skipped = $rejected = 0;

        foreach ($request->rows as $row) {
            try {
                $dt = Carbon::createFromFormat('Y-m-d H:i', $row['date'] . ' ' . $row['time'], 'UTC');
            } catch (\Exception) {
                $results[] = ['status' => 'error', 'near_match_diff' => null, 'near_match_call' => null];
                continue;
            }

            $result = $matcher->processRow(
                swlCall:   $row['swl_call'],
                theircall: $row['theircall'],
                band:      $row['band'],
                mode:      $row['mode'],
                dt:        $dt,
                rstRcvd:   $row['rst_rcvd'] ?? null,
                swlName:   $row['swl_name'] ?? null,
                swlQth:    $row['swl_qth']  ?? null,
                eventId:   $eventId,
            );

            $near = $result['rejected_entry'];
            $results[] = [
                'status'          => $result['status'],
                'near_match_diff' => $near?->near_match_time_diff_seconds,
                'near_match_call' => $near?->nearMatchQso?->call,
            ];

            match ($result['status']) {
                'matched'  => $matched++,
                'skipped'  => $skipped++,
                'rejected' => $rejected++,
                default    => null,
            };
        }

        return response()->json([
            'ok'       => true,
            'results'  => $results,
            'matched'  => $matched,
            'skipped'  => $skipped,
            'rejected' => $rejected,
        ]);
    }
}
