<?php

return [

    'name'        => env('CLUB_NAME', 'My Radio Club'),
    'callsign'    => env('CLUB_CALLSIGN', 'XX0XXX'),
    'gridsquare'  => env('CLUB_GRIDSQUARE', 'JJ00aa'),

    /*
     | Text shown in the footer, e.g. "My Radio Club · XX0XXX · Award Logbook".
     | Defaults to "<CLUB_NAME> · <CLUB_CALLSIGN> · Award Logbook".
     */
    'footer_text' => env('CLUB_FOOTER_TEXT'),

    /*
     | URL or absolute path (relative to public/) of the header logo.
     | Drop a replacement file on the server and point this var to it —
     | no code change needed.
     */
    'logo_url'    => env('CLUB_LOGO_URL', '/club_logo.png'),

];
