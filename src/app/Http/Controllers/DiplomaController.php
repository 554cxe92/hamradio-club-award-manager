<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Services\DiplomaGeneratorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DiplomaController extends Controller
{
    public function __construct(private DiplomaGeneratorService $generator) {}

    /**
     * Generate (or serve cached) diploma PDF for a given callsign.
     * Route: GET /event/{slug}/diploma-pdf?callsign=HB9ABC[&mode=CW]
     *
     * The optional ?mode selects a specific diploma category (CW / Phone / Digital / Mixed).
     * When omitted, the mode is derived automatically (legacy single-diploma behaviour).
     */
    public function download(Request $request, string $slug): StreamedResponse
    {
        $event    = Event::where('slug', $slug)->firstOrFail();
        $callsign = strtoupper(trim($request->query('callsign', '')));
        $mode     = $request->query('mode') ?: null;

        if (!$callsign && auth()->check()) {
            $callsign = auth()->user()->callsign();
        }

        abort_if(!$callsign, 400, 'Callsign is required.');

        $qsos = Qso::where('call', $callsign)
            ->whereHas('log', fn($q) => $q->where('event_id', $event->id))
            ->get(['band', 'mode', 'call', 'dxcc', 'cont'])
            ->toArray();

        abort_if(empty($qsos), 404, 'No contacts found for this callsign.');

        $mockProfile = (object) ['callsign' => $callsign];

        try {
            $path = $this->generator->generate($event, $mockProfile, $qsos, $mode);
        } catch (\RuntimeException $e) {
            abort(403, $e->getMessage());
        }

        $modeSuffix = $mode ? '_' . strtolower($mode) : '';
        $filename   = $event->slug . '_diploma_' . $callsign . $modeSuffix . '.pdf';

        return Storage::disk('uploads')->download($path, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
