<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Qso;
use App\Models\QsoLog;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdifExportController extends Controller
{
    /**
     * Download the authenticated operator's QSOs for an event as ADIF.
     * Route: GET /event/{slug}/adif
     */
    public function __invoke(Request $request, string $slug): StreamedResponse
    {
        $event   = Event::where('slug', $slug)->firstOrFail();
        $profile = $request->user()->profile;

        abort_if(! $profile, 403, 'No operator profile found.');

        $logIds = QsoLog::where('event_id', $event->id)
            ->where('profile_id', $profile->id)
            ->pluck('id');

        abort_if($logIds->isEmpty(), 404, 'No logs found for this event.');

        $qsos = Qso::whereIn('log_id', $logIds)
            ->orderBy('qso_date')
            ->get();

        $lines   = [];
        $appName = config('club.name', config('app.name'));
        $lines[] = $appName . ' - ADIF export';
        $programId = Str::slug($appName, '-');
        $lines[] = '<PROGRAMID:' . strlen($programId) . '>' . $programId;
        $lines[] = '<EOH>';
        $lines[] = '';

        foreach ($qsos as $qso) {
            $fields = [];

            $fields[] = $this->field('CALL',             $qso->call);
            $fields[] = $this->field('STATION_CALLSIGN', $event->callsign);
            $fields[] = $this->field('OPERATOR',         $profile->callsign);

            if ($qso->band)    $fields[] = $this->field('BAND',    $qso->band);
            if ($qso->mode)    $fields[] = $this->field('MODE',    $qso->mode);
            if ($qso->submode) $fields[] = $this->field('SUBMODE', $qso->submode);
            if ($qso->freq)    $fields[] = $this->field('FREQ',    (string) $qso->freq);

            if ($qso->qso_date) {
                $fields[] = $this->field('QSO_DATE', $qso->qso_date->format('Ymd'));
                $fields[] = $this->field('TIME_ON',  $qso->qso_date->format('His'));
            }

            if ($qso->rst_sent)    $fields[] = $this->field('RST_SENT', $qso->rst_sent);
            if ($qso->rst_rcvd)    $fields[] = $this->field('RST_RCVD', $qso->rst_rcvd);
            if ($qso->dxcc) $fields[] = $this->field('DXCC',     (string) $qso->dxcc);
            if ($qso->country)     $fields[] = $this->field('COUNTRY',  $qso->country);

            $fields[] = '<EOR>';
            $lines[]   = implode(' ', $fields);
        }

        $content  = implode("\r\n", $lines);
        $filename = $event->slug . '_' . $profile->callsign . '.adi';

        return response()->streamDownload(
            fn () => print($content),
            $filename,
            ['Content-Type' => 'text/plain; charset=UTF-8']
        );
    }

    private function field(string $name, string $value): string
    {
        return '<' . $name . ':' . strlen($value) . '>' . $value;
    }
}
