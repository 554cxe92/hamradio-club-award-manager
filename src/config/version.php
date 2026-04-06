<?php

/**
 * App version and build date.
 *
 * In production the CI pipeline sets APP_VERSION and APP_BUILD_DATE in .env
 * before the FTP upload so that .git is never required on the server.
 *
 * In development both values are read from git automatically.
 * The file is cached by `php artisan config:cache`, so shell_exec runs once.
 */

$version   = env('APP_VERSION');
$buildDate = env('APP_BUILD_DATE');

if ((! $version || ! $buildDate) && is_dir(base_path('.git'))) {
    try {
        if (! $version) {
            $v = trim((string) shell_exec('git describe --tags --always 2>/dev/null'));
            if ($v !== '') $version = $v;
        }
        if (! $buildDate) {
            $d = trim((string) shell_exec('git log -1 --format="%cd" --date=format:"%d/%m/%Y %H:%M UTC" 2>/dev/null'));
            if ($d !== '') $buildDate = $d;
        }
    } catch (\Throwable) {}
}

if ($version && preg_match('/^\d+\.\d+/', $version)) {
    $version = 'v' . $version;
}

return [
    'version'    => $version    ?: 'dev',
    'build_date' => $buildDate  ?: date('d/m/Y H:i \U\T\C'),

    /*
     | URL to the source code repository, shown as a "Source" link in the
     | footer to satisfy AGPLv3 §13 (users interacting with the app over the
     | network must be able to obtain the corresponding source).
     | Override in .env if you run a modified fork.
     */
    'source_url' => env('APP_SOURCE_URL', 'https://github.com/554cxe92/hamradio-club-award-manager'),
];
