<?php

return [
    // Send the CSP as Content-Security-Policy-Report-Only (browser logs violations
    // in the console but blocks nothing). Use to try a stricter policy safely.
    'csp_report_only' => env('CSP_REPORT_ONLY', false),
];
