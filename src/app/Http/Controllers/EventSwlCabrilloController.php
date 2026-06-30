<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\CabrilloParser;
use App\Services\SwlMatchingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class EventSwlCabrilloController extends Controller
{
    public function upload(Request $request, string $slug, CabrilloParser $parser, SwlMatchingService $matcher): JsonResponse
    {
        $event = Event::where('slug', $slug)->firstOrFail();

        $request->validate([
            'file' => 'required|file|max:4096',
        ]);

        $content = file_get_contents($request->file('file')->getRealPath());
        $data    = $parser->parse($content);

        if (empty($data['callsign'])) {
            return response()->json(['message' => __('app.swl.noCabrilloCallsign')], 422);
        }

        $swlCall = $data['callsign'];
        $swlName = $data['name'] ? trim($data['name']) : null;
        $swlQth  = $data['qth']  ? trim($data['qth'])  : null;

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
                eventId:   $event->id,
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
