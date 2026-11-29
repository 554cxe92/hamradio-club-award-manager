<?php

return [
    // Send the CSP as Content-Security-Policy-Report-Only (browser logs violations
    // in the console but blocks nothing). Use to try a stricter policy safely.
    'csp_report_only' => env('CSP_REPORT_ONLY', false),

    // Always send Strict-Transport-Security. Needed on Plesk, where TLS ends at the
    // nginx proxy and the request looks like plain HTTP to PHP. public/.htaccess
    // already forces HTTPS there. Defaults to on in production only.
    'hsts' => env('HSTS_ENABLED', env('APP_ENV') === 'production'),
];
