<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>@yield('title', 'Cockpit — ' . config('app.name', 'Award Logbook'))</title>
    <link rel="icon" href="/favicon.ico" sizes="any">

    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="{{ config('cdn.alpinejs.url') }}" integrity="{{ config('cdn.alpinejs.integrity') }}" crossorigin="anonymous"></script>

    <style>[x-cloak] { display: none !important; }</style>
    <link rel="manifest" href="/manifest.json">
    @stack('styles')

    {{-- Matomo Analytics --}}
    @if(config('matomo.enabled'))
    <!-- Matomo -->
    <script>
      var _paq = window._paq = window._paq || [];
      _paq.push(['trackPageView']);
      _paq.push(['enableLinkTracking']);
      (function() {
        var u="//{{ parse_url(config('matomo.url'), PHP_URL_HOST) }}/";
        _paq.push(['setTrackerUrl', u+'matomo.php']);
        _paq.push(['setSiteId', '{{ config('matomo.site_id') }}']);
        var d=document, g=d.createElement('script'), s=d.getElementsByTagName('script')[0];
        g.async=true; g.src=u+'matomo.js'; s.parentNode.insertBefore(g,s);
      })();
    </script>
    <noscript><p><img referrerpolicy="no-referrer-when-downgrade" src="//{{ parse_url(config('matomo.url'), PHP_URL_HOST) }}/matomo.php?idsite={{ config('matomo.site_id') }}&amp;rec=1" style="border:0;" alt="" /></p></noscript>
    <!-- End Matomo Code -->
    @endif

    <script>
        // Register service worker only for the mobile cockpit PWA
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function() {
                navigator.serviceWorker.register('/sw.js', { scope: '/dashboard/cockpit' })
                    .then(function(registration) {
                        console.log('Cockpit ServiceWorker registered');
                    })
                    .catch(function(error) {
                        console.log('ServiceWorker registration failed: ', error);
                    });
            });
        }
    </script>
</head>
<body class="h-full bg-gray-50 overscroll-none overflow-hidden">

    {{-- ── Minimal Cockpit Header ──────────────────────────────────────────── --}}
    <header class="bg-white border-b border-gray-200 shadow-sm flex items-center justify-between px-3 h-14">
        <div class="flex items-center gap-2">
            <img src="{{ config('club.logo_url') }}" alt="{{ config('club.callsign') }}"
                 class="h-8 w-auto object-contain flex-shrink-0">
            <span class="font-mono font-bold text-sm text-gray-800">{{ auth()->user()->callsign() }}</span>
        </div>
        <div class="flex items-center gap-2">
            {{-- Language switcher (dropdown) --}}
            <div class="relative" x-data="{ open: false }">
                <button @click="open = !open" @click.outside="open = false"
                        class="flex items-center gap-0.5 text-[10px] font-bold px-1.5 py-1 rounded hover:bg-gray-100 transition">
                    {{ strtoupper(app()->getLocale()) }}
                    <svg class="w-2.5 h-2.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>
                <div x-show="open" x-cloak x-transition
                     class="absolute right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg py-1 z-50 min-w-[3rem]">
                    @foreach (['en' => 'EN', 'de' => 'DE', 'fr' => 'FR', 'it' => 'IT'] as $code => $label)
                        <a href="{{ route('locale.switch', $code) }}"
                           class="block px-2.5 py-1 text-[10px] text-center transition
                                  {{ app()->getLocale() === $code
                                     ? 'bg-blue-50 text-blue-700 font-bold'
                                     : 'text-gray-600 hover:bg-gray-50' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
            </div>
            <form method="POST" action="{{ route('auth.logout') }}">
                @csrf
                <button type="submit" class="text-xs text-gray-500 hover:text-red-600 transition font-medium">
                    {{ __('app.header.logout') }}
                </button>
            </form>
        </div>
    </header>

    {{-- ── Flash messages ──────────────────────────────────────────────────── --}}
    @if(session('status') || session('success'))
        <div class="bg-green-50 border-b border-green-200 text-green-800 text-xs px-4 py-2 text-center">
            {{ session('status') ?? session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="bg-red-50 border-b border-red-200 text-red-800 text-xs px-4 py-2 text-center">
            {{ session('error') }}
        </div>
    @endif

    {{-- ── Page content ────────────────────────────────────────────────────── --}}
    <main class="h-[calc(100vh-3.5rem)] overflow-y-auto">
        @yield('content')
    </main>

    @stack('scripts')
</body>
</html>
