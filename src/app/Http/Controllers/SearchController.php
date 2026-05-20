<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Qso;
use App\Services\DiplomaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __construct(private DiplomaService $diplomaService) {}

    /**
     * GET /search?callsign=HB9VC&event_id=1
     * Returns JSON — called via HTMX fetch from the event page.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $callsign = strtoupper(trim($request->query('callsign', '')));
        $eventId  = $request->query('event_id');

        if (strlen($callsign) < 3) {
            return response()->json(['error' => 'Callsign too short.'], 400);
        }

        // Load event for date range + conditions
        $event = $eventId ? Event::find($eventId) : null;

        $query = Qso::where('call', $callsign)
            ->when($event, fn($q) => $q->whereHas('log', fn($q2) =>
                $q2->where('event_id', $event->id)
            ))
            ->when($event, fn($q) =>
                $q->whereBetween('qso_date', [$event->start_date, $event->end_date])
            )
            ->orderByDesc('qso_date')
            ->limit(500);

        $qsos = $query->get();

        $allowed = $event?->allowed_bands_modes ?? [];

        // Build band/mode matrix, discarding QSOs outside allowed combinations
        $matrix  = [];
        $qsoData = [];
        foreach ($qsos as $q) {
            $band = $q->band ?? 'Unknown';
            $mode = $q->mode ?? 'Unknown';

            if (!empty($allowed) && (!isset($allowed[$band]) || !in_array($mode, $allowed[$band]))) {
                continue; // discard non-allowed band/mode
            }

            $matrix[$band][$mode] = ($matrix[$band][$mode] ?? 0) + 1;
            $qsoData[] = [
                'band' => $band,
                'mode' => $mode,
                'call' => $q->call,
                'dxcc' => $q->dxcc,
                'cont' => $q->cont,
            ];
        }

        $count = array_sum(array_map(fn($modes) => array_sum($modes), $matrix));

        // Diploma eligibility
        $diploma = null;
        $conditions = $event?->diploma_conditions;
        if (is_array($conditions) && count($conditions) > 0) {
            $eventDxccInfo = [];
            if ($event?->home_dxcc && $event?->home_continent) {
                $eventDxccInfo = ['dxcc' => $event->home_dxcc, 'cont' => $event->home_continent];
            }

            if ($count === 0) {
                // No QSOs yet: classify the callsign via DXCC lookup so we can show
                // the requirement that applies to this specific operator category.
                $operatorType = $this->diplomaService->classifyCallsign($callsign, $eventDxccInfo);
                $requiredQsos = $this->diplomaService->getApplicableMinQsos($operatorType, $conditions);
                $diploma = [
                    'eligible'      => false,
                    'progress'      => "0/{$requiredQsos} QSOs",
                    'operator_type' => $operatorType,
                ];
            } else {
                $diploma = $this->diplomaService->checkEligibility($qsoData, $conditions, $eventDxccInfo);
            }
        }

        return response()->json([
            'callsign' => $callsign,
            'count'    => $count,
            'matrix'   => $matrix,
            'diploma'  => $diploma,
        ]);
    }
}
