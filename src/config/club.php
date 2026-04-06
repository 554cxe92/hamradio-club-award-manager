<?php

return [

    'name'        => env('CLUB_NAME', 'RACS Radioclub'),
    'callsign'    => env('CLUB_CALLSIGN', 'HB9VC'),
    'gridsquare'  => env('CLUB_GRIDSQUARE', 'JN46'),

    /*
     | Text shown in the footer, e.g. "RACS Radioclub · HB9VC · Award Logbook".
     | Defaults to "<CLUB_NAME> · <CLUB_CALLSIGN> · Award Logbook".
     */
    'footer_text' => env('CLUB_FOOTER_TEXT'),

    /*
     | URL or absolute path (relative to public/) of the header logo.
     | Drop a replacement file on the server and point this var to it —
     | no code change needed.
     */
    'logo_url'    => env('CLUB_LOGO_URL', '/racs_logo.png'),

];
