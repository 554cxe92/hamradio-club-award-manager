<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Qso;
use App\Models\SwlEntry;
use App\Services\DiplomaService;
use App\Services\DxccLookupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __construct(
        private DiplomaService    $diplomaService,
        private DxccLookupService $dxccLookup,
    ) {}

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

        $conditions    = $event?->diploma_conditions;
        $eventDxccInfo = ($event && is_array($conditions) && count($conditions) > 0)
            ? $this->resolveEventDxccInfo($event)
            : [];

        // QSO diploma eligibility
        $diploma       = null;
        $eligibleModes = [];
        if (is_array($conditions) && count($conditions) > 0) {
            if ($count === 0) {
                // No QSOs yet: classify via DXCC lookup to show the applicable requirement.
                $operatorType = $this->diplomaService->classifyCallsign($callsign, $eventDxccInfo);
                $requiredQsos = $this->diplomaService->getApplicableMinQsos($operatorType, $conditions);
                $diploma = [
                    'eligible'          => false,
                    'progress'          => "0/{$requiredQsos} QSOs",
                    'operator_type'     => $operatorType,
                    'counted'           => 0,
                    'max_per_band_mode' => 0,
                ];
            } else {
                $diploma       = $this->diplomaService->checkEligibility($qsoData, $conditions, $eventDxccInfo);
                $eligibleModes = $this->diplomaService->eligibleModes($qsoData, $conditions, $eventDxccInfo);
            }
        }

        // SWL diploma eligibility — runs whenever an event is identified, regardless of
        // whether diploma conditions are configured (SWL entries may still be shown).
        $swlDiploma       = null;
        $swlEligibleModes = [];
        $swlMatrix        = [];
        if ($event) {
            $swlEntries = SwlEntry::where('swl_call', $callsign)
                ->whereHas('qso.log', fn($q) => $q->where('event_id', $event->id))
                ->with('qso:id,band,mode,dxcc,cont')
                ->get();

            if ($swlEntries->isNotEmpty()) {
                $swlQsoData = $swlEntries->map(fn($e) => [
                    'band' => $e->qso->band,
                    'mode' => $e->qso->mode,
                    'call' => $callsign,
                    'dxcc' => $e->qso->dxcc,
                    'cont' => $e->qso->cont,
                ])->toArray();

                // Build raw band/mode matrix for the SWL observations table
                foreach ($swlQsoData as $obs) {
                    $b = $obs['band'] ?? 'Unknown';
                    $m = $obs['mode'] ?? 'Unknown';
                    $swlMatrix[$b][$m] = ($swlMatrix[$b][$m] ?? 0) + 1;
                }

                if (is_array($conditions) && count($conditions) > 0) {
                    $swlDiploma       = $this->diplomaService->checkEligibility($swlQsoData, $conditions, $eventDxccInfo);
                    $swlEligibleModes = $this->diplomaService->eligibleModes($swlQsoData, $conditions, $eventDxccInfo);
                } else {
                    $swlDiploma = [
                        'eligible'          => false,
                        'progress'          => count($swlQsoData) . ' observation(s) logged',
                        'operator_type'     => 'default',
                        'counted'           => count($swlQsoData),
                        'max_per_band_mode' => 0,
                    ];
                }
                $swlDiploma['swl_count'] = count($swlQsoData);
            }
        }

        return response()->json([
            'callsign'           => $callsign,
            'count'              => $count,
            'matrix'             => $matrix,
            'diploma'            => $diploma,
            'eligible_modes'     => $eligibleModes,
            'swl_diploma'        => $swlDiploma,
            'swl_eligible_modes' => $swlEligibleModes,
            'swl_matrix'         => $swlMatrix,
        ]);
    }

    /**
     * Resolve the event's home DXCC info for operator classification.
     * Uses the explicit home_dxcc/home_continent fields when set; falls back
     * to a DXCC lookup on the event callsign so classification works even
     * when the admin hasn't filled in those fields yet.
     */
    private function resolveEventDxccInfo(?Event $event): array
    {
        if (!$event) {
            return [];
        }

        if ($event->home_dxcc && $event->home_continent) {
            return ['dxcc' => $event->home_dxcc, 'cont' => $event->home_continent];
        }

        $lookup = $this->dxccLookup->lookup($event->callsign);
        return $lookup ? ['dxcc' => $lookup['dxcc'], 'cont' => $lookup['cont']] : [];
    }
}
