<?php

return [
    'enabled' => env('MATOMO_ENABLED', false),
    'url' => env('MATOMO_URL', 'https://analytics.ioiart.net'),
    'site_id' => env('MATOMO_SITE_ID', '1'),
    'tracker_script' => env('MATOMO_TRACKER_SCRIPT', '/matomo.js'),
];