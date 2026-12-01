<?php

namespace App\Http\Controllers;

use App\Support\UserFacingError;
use App\Models\Event;
use App\Models\Qso;
use App\Models\SwlEntry;
use App\Services\DiplomaGeneratorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DiplomaController extends Controller
{
    public function __construct(private DiplomaGeneratorService $generator) {}

    /**
     * Generate (or serve cached) diploma PDF for a given callsign.
     * Route: GET /event/{slug}/diploma-pdf?callsign=HB9ABC[&mode=CW][&type=swl]
     *
     * ?type=swl  — generate an SWL diploma based on swl_entries instead of QSOs.
     * ?mode      — selects a specific diploma category (CW / Phone / Digital / Mixed).
     */
    public function download(Request $request, string $slug): StreamedResponse
    {
        $event     = Event::where('slug', $slug)->firstOrFail();
        $callsign  = strtoupper(trim($request->query('callsign', '')));
        $mode      = $request->query('mode') ?: null;
        $awardType = $request->query('type', 'qso') === 'swl' ? 'swl' : 'qso';

        if (!$callsign && auth()->check()) {
            $callsign = auth()->user()->callsign();
        }

        abort_if(!$callsign, 400, 'Callsign is required.');

        if ($awardType === 'swl') {
            $swlEntries = SwlEntry::where('swl_call', $callsign)
                ->whereHas('qso.log', fn($q) => $q->where('event_id', $event->id))
                ->with('qso:id,band,mode,dxcc,cont')
                ->get();

            abort_if($swlEntries->isEmpty(), 404, 'No SWL observations found for this callsign.');

            $qsos = $swlEntries->map(fn($e) => [
                'band' => $e->qso->band,
                'mode' => $e->qso->mode,
                'call' => $callsign,
                'dxcc' => $e->qso->dxcc,
                'cont' => $e->qso->cont,
            ])->toArray();
        } else {
            $qsos = Qso::where('call', $callsign)
                ->whereHas('log', fn($q) => $q->where('event_id', $event->id))
                ->get(['band', 'mode', 'call', 'dxcc', 'cont'])
                ->toArray();

            abort_if(empty($qsos), 404, 'No contacts found for this callsign.');
        }

        $mockProfile = (object) ['callsign' => $callsign];

        try {
            $path = $this->generator->generate($event, $mockProfile, $qsos, $mode, $awardType);
        } catch (\RuntimeException $e) {
            abort(403, UserFacingError::message($e, 'The diploma could not be generated.'));
        }

        $typeSuffix = $awardType === 'swl' ? '_swl' : '';
        $modeSuffix = $mode ? '_' . strtolower($mode) : '';
        $safeCallsign = str_replace('/', '-', $callsign);
        $filename   = $event->slug . '_diploma_' . $safeCallsign . $typeSuffix . $modeSuffix . '.pdf';

        return Storage::disk('uploads')->download($path, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
