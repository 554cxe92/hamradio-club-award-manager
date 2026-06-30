<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CabrilloParser;
use App\Services\SwlMatchingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class SwlCabrilloController extends Controller
{
    public function upload(Request $request, CabrilloParser $parser, SwlMatchingService $matcher): JsonResponse
    {
        $request->validate([
            'file'     => 'required|file|max:4096',
            'event_id' => 'nullable|integer|exists:events,id',
        ]);

        $content = file_get_contents($request->file('file')->getRealPath());
        $data    = $parser->parse($content);

        if (empty($data['callsign'])) {
            return response()->json(['message' => __('app.swl.noCabrilloCallsign')], 422);
        }

        $swlCall = $data['callsign'];
        $swlName = $data['name'] ? trim($data['name']) : null;
        $swlQth  = $data['qth']  ? trim($data['qth'])  : null;
        $eventId = $request->filled('event_id') ? $request->integer('event_id') : null;

        $matched  = 0;
        $skipped  = 0;
        $rejected = 0;

        foreach ($data['qsos'] as $row) {
            if (! $row['band'] || ! $row['theircall']) {
                continue;
            }

            try {
                $dt = Carbon::createFromFormat('Y-m-d Hi', $row['date'] . ' ' . $row['time'], 'UTC');
            } catch (\Exception) {
                continue;
            }

            $result = $matcher->processRow(
                swlCall:   $swlCall,
                theircall: $row['theircall'],
                band:      $row['band'],
                mode:      $row['mode'],
                dt:        $dt,
                rstRcvd:   $row['rst_rcvd'],
                swlName:   $swlName,
                swlQth:    $swlQth,
                eventId:   $eventId,
                mycall:    $row['mycall'],
            );

            match ($result['status']) {
                'matched'  => $matched++,
                'skipped'  => $skipped++,
                'rejected' => $rejected++,
                default    => null,
            };
        }

        return response()->json([
            'ok'       => true,
            'swl_call' => $swlCall,
            'total'    => count($data['qsos']),
            'matched'  => $matched,
            'skipped'  => $skipped,
            'rejected' => $rejected,
        ]);
    }
}
