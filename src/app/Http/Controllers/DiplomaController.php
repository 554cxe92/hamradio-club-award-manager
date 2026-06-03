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
     * Route: GET /event/{slug}/diploma-pdf?callsign=HB9ABC
     */
    public function download(Request $request, string $slug): StreamedResponse
    {
        $event    = Event::where('slug', $slug)->firstOrFail();
        $callsign = strtoupper(trim($request->query('callsign')));

        // If no callsign provided, fallback to logged-in user
        if (!$callsign && auth()->check()) {
            $callsign = auth()->user()->callsign();
        }

        abort_if(!$callsign, 400, 'Callsign is required.');

        // Gather QSOs for this callsign in this event
        // Note: We search by 'call' in the qsos table, NOT by the uploader's profile.
        // The diploma is for the station CONTACTED (the one searching),
        // or if an operator is logged in, it's for their activity.
        // Actually, in the public search, users search for THEIR callsign to see if HB9VC contacted them.
        $qsos = Qso::where('call', $callsign)
            ->whereHas('log', fn($q) => $q->where('event_id', $event->id))
            ->get(['band', 'mode', 'call', 'dxcc', 'cont'])
            ->toArray();

        abort_if(empty($qsos), 404, 'No contacts found for this callsign.');

        // We need a Profile-like object for the generator, or just a mock
        // because the generator expects a Profile model to get the callsign.
        // Let's create a simple object that mimics the Profile's callsign property.
        $mockProfile = (object) ['callsign' => $callsign];

        try {
            // Note: The generator uses $profile->callsign
            $path = $this->generator->generate($event, $mockProfile, $qsos);
        } catch (\RuntimeException $e) {
            abort(403, $e->getMessage());
        }

        $filename = $event->slug . '_diploma_' . $callsign . '.pdf';

        return Storage::disk('uploads')->download($path, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
