<?php

/*
 * Pinned third-party CDN assets (exact version + SRI hash).
 *
 * The data lives in cdn.json next to this file and is maintained by
 * `make cdn-pin` (scripts/cdn-pin.py). Do not edit url/version/integrity by hand.
 *
 * Usage in Blade:
 *   <script src="{{ config('cdn.alpinejs.url') }}"
 *           integrity="{{ config('cdn.alpinejs.integrity') }}" crossorigin="anonymous" defer></script>
 */

return json_decode(
    file_get_contents(__DIR__.'/cdn.json'),
    true,
    flags: JSON_THROW_ON_ERROR
)['assets'];
