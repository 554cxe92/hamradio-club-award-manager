<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="h-full bg-gray-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name'))</title>
    <link rel="icon" href="/favicon.ico" sizes="any">

    {{-- Tailwind CSS via CDN (replaced by Vite build in production) --}}
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="{{ config('cdn.alpinejs.url') }}" integrity="{{ config('cdn.alpinejs.integrity') }}" crossorigin="anonymous"></script>

    <link rel="stylesheet" href="{{ config('cdn.flatpickr_css.url') }}" integrity="{{ config('cdn.flatpickr_css.integrity') }}" crossorigin="anonymous">

    <style>[x-cloak] { display: none !important; }</style>
    @stack('styles')
    
    <script>
        // Unregister any stale service worker on non-cockpit pages
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.getRegistrations().then(function(registrations) {
                registrations.forEach(function(r) { r.unregister(); });
            });
        }
    </script>
    
    {{-- Matomo Analytics --}}
    @if(config('matomo.enabled'))
    <!-- Matomo -->
    <script>
      var _paq = window._paq = window._paq || [];
      /* tracker methods like "setCustomDimension" should be called before "trackPageView" */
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
</head>
<body class="h-full flex flex-col">

    {{-- ── Header ─────────────────────────────────────────────────────────── --}}
    <header class="bg-white border-b border-gray-200 sticky top-0 z-30 shadow-sm">
        <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 flex items-center justify-between h-14 sm:h-20">

            <a href="{{ route('home') }}" class="flex items-center hover:opacity-80 transition flex-shrink-0">
                <img src="{{ config('club.logo_url') }}" alt="{{ config('club.callsign') }} logo"
                     class="h-10 sm:h-[63px] w-auto object-contain">
            </a>

            <nav class="flex items-center gap-2 sm:gap-4 text-xs sm:text-sm font-medium">
                <a href="{{ route('home') }}" class="text-gray-600 hover:text-gray-900 hidden sm:inline">{{ __('app.header.events') }}</a>

                @auth
                    @if(auth()->user()->isAdmin())
                        {{-- Admin dropdown --}}
                        <div class="relative hidden sm:block" x-data="{ open: false }">
                            <button @click="open = !open" @click.outside="open = false"
                                    class="flex items-center gap-1 text-gray-600 hover:text-gray-900 text-xs sm:text-sm font-medium">
                                {{ __('app.header.admin') }}
                                <svg class="w-3 h-3 text-gray-400 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>
                            <div x-show="open" x-cloak x-transition
                                 class="absolute left-0 top-full mt-2 bg-white border border-gray-200 rounded-lg shadow-lg z-50 w-52 py-1">
                                <a href="{{ route('admin.index') }}"
                                   class="block px-4 py-2 text-sm font-semibold text-gray-800 hover:bg-gray-50">
                                    {{ __('app.header.adminEventManager') }}
                                </a>
                                <div class="border-t border-gray-100 my-1 mx-3"></div>
                                <a href="{{ route('admin.index') }}#users"
                                   class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                    {{ __('app.admin.tabUsers') }}
                                </a>
                                <a href="{{ route('admin.index') }}#backup"
                                   class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                    {{ __('app.admin.tabBackup') }}
                                </a>
                                <a href="{{ route('admin.index') }}#config"
                                   class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                    {{ __('app.admin.tabEmailSettings') }}
                                </a>
                                <div class="border-t border-gray-100 my-1 mx-3"></div>
                                <p class="px-4 py-1 text-xs font-semibold text-gray-400 uppercase tracking-wide">{{ __('app.admin.tabTools') }}</p>
                                <a href="{{ route('admin.index') }}#tools"
                                   class="block px-4 py-2 pl-6 text-sm text-gray-700 hover:bg-gray-50">
                                    {{ __('app.admin.dxccUpdateTitle') }}
                                </a>
                                <a href="{{ route('admin.index') }}#schedule"
                                   class="block px-4 py-2 pl-6 text-sm text-gray-700 hover:bg-gray-50">
                                    {{ __('app.admin.tabSchedule') }}
                                </a>
                            </div>
                        </div>
                    @endif
                    <a href="{{ route('dashboard.index') }}" class="text-gray-600 hover:text-gray-900">{{ __('app.header.dashboard') }}</a>
                    <a href="{{ route('dashboard.activity.index') }}" class="text-gray-600 hover:text-gray-900 hidden sm:inline">{{ __('app.header.activity') }}</a>
                    <a href="{{ route('dashboard.propagation') }}" class="text-gray-600 hover:text-gray-900 hidden sm:inline">Propagation</a>
                    <a href="{{ route('dashboard.swl.entry') }}" class="text-gray-600 hover:text-gray-900 hidden sm:inline">{{ __('app.header.swlEntry') }}</a>

                    <span class="text-gray-400 hidden sm:inline">|</span>
                    <a href="{{ route('dashboard.profile') }}" class="text-gray-700 hover:text-blue-600 font-semibold transition">
                        {{ auth()->user()->callsign() }}
                    </a>

                    <form method="POST" action="{{ route('auth.logout') }}">
                        @csrf
                        <button type="submit" class="text-gray-600 hover:text-red-600 transition">{{ __('app.header.logout') }}</button>
                    </form>
                @else
                    <a href="{{ route('auth.login') }}"
                       class="inline-flex items-center px-3 py-1 sm:px-4 sm:py-1.5 bg-blue-700 text-white rounded-md hover:bg-blue-800 transition text-xs sm:text-sm">
                        {{ __('app.header.login') }}
                    </a>
                    <a href="{{ route('auth.register') }}" class="text-gray-600 hover:text-gray-900 hidden sm:inline">{{ __('app.header.signup') }}</a>
                @endauth

                {{-- Language switcher — dropdown --}}
                <div class="relative ml-1 sm:ml-2 border-l border-gray-200 pl-2 sm:pl-3" x-data="{ open: false }">
                    <button @click="open = !open" @click.outside="open = false"
                            class="flex items-center gap-1 text-xs font-bold px-2 py-1 rounded hover:bg-gray-100 transition">
                        {{ strtoupper(app()->getLocale()) }}
                        <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div x-show="open" x-cloak x-transition
                         class="absolute right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg py-1 z-50 min-w-[3.5rem]">
                        @foreach (['en' => 'EN', 'de' => 'DE', 'fr' => 'FR', 'it' => 'IT'] as $code => $label)
                            <a href="{{ route('locale.switch', $code) }}"
                               class="block px-3 py-1.5 text-xs text-center transition
                                      {{ app()->getLocale() === $code
                                         ? 'bg-blue-50 text-blue-700 font-bold'
                                         : 'text-gray-600 hover:bg-gray-50' }}">
                                {{ $label }}
                            </a>
                        @endforeach
                    </div>
                </div>

                <img src="/swiss-made.png" alt="Swiss Made"
                     class="h-[40px] sm:h-[52px] w-auto object-contain ml-px">
            </nav>
        </div>
    </header>

    {{-- ── Global Session Bar (HUD) ────────────────────────────────────────── --}}
    @if(!empty($globalActiveSession))
        <div class="bg-black/25 backdrop-blur-md text-black shadow-lg sticky top-[80px] z-20 border-b border-black/10">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <span class="relative flex h-2.5 w-2.5">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                        <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-red-600 shadow-[0_0_5px_rgba(220,38,38,0.8)]"></span>
                    </span>
                    <span class="text-sm font-bold tracking-tight uppercase">
                        {{ __('app.session.started') }}:
                        <span class="font-mono text-xs bg-black/30 text-black px-2 py-0.5 rounded ml-1">
                            {{ $globalActiveSession->event->callsign }} · {{ strtoupper($globalActiveSession->band) }} · {{ $globalActiveSession->mode }}
                        </span>
                    </span>
                </div>

                <div class="flex items-center gap-4">
                    <span class="text-[10px] uppercase font-bold opacity-70 hidden sm:inline">
                        {{ __('app.session.onAirSince') }} {{ $globalActiveSession->started_at->format('H:i') }} UTC
                    </span>

                    <form method="POST" action="{{ route('dashboard.session.end') }}">
                        @csrf
                        <input type="hidden" name="event_id" value="{{ $globalActiveSession->event_id }}">
                        <input type="hidden" name="session_id" value="{{ $globalActiveSession->id }}">
                        <button type="submit"
                                class="bg-red-600 hover:bg-red-700 text-white px-3 py-1 rounded text-[10px] font-black uppercase transition-all active:scale-95 shadow-md"
                                onclick="return confirm('{{ addslashes(__('app.session.qrtConfirm')) }}')">
                            QRT
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @endif

    {{-- ── Flash messages ──────────────────────────────────────────────────── --}}
    @if(session('status'))
        <div class="bg-green-50 border-b border-green-200 text-green-800 text-sm px-4 py-2.5 text-center">
            {{ session('status') }}
        </div>
    @endif
    @if(session('warning'))
        <div class="bg-yellow-50 border-b border-yellow-200 text-yellow-800 text-sm px-4 py-2.5 text-center">
            {{ session('warning') }}
        </div>
    @endif
    @if(session('error'))
        <div class="bg-red-50 border-b border-red-200 text-red-800 text-sm px-4 py-2.5 text-center">
            {{ session('error') }}
        </div>
    @endif

    {{-- ── Page content ────────────────────────────────────────────────────── --}}
    <main class="flex-1">
        @yield('content')
    </main>

    {{-- ── Footer ─────────────────────────────────────────────────────────── --}}
    <footer class="bg-white border-t border-gray-200 text-center text-[10px] sm:text-xs text-gray-400 py-3 sm:py-4 px-3 space-y-1">
        <div>{{ config('club.footer_text') ?: config('club.name') . ' · ' . config('club.callsign') . ' · Award Logbook' }}</div>
        <div>{{ config('version.version') }} &middot; {{ config('version.build_date') }} &copy; 2026 Christian Ioiart (HB9HWY) &middot; <a href="https://www.gnu.org/licenses/agpl-3.0.html" target="_blank" rel="noopener" class="underline hover:text-gray-600">AGPLv3</a> &middot; <a href="{{ config('version.source_url') }}" target="_blank" rel="noopener" class="underline hover:text-gray-600">Source</a></div>
    </footer>

    <script src="{{ config('cdn.flatpickr_js.url') }}" integrity="{{ config('cdn.flatpickr_js.integrity') }}" crossorigin="anonymous"></script>
    <script>
    function makeFlatpickr(el, opts) {
        return flatpickr(el, Object.assign({
            enableTime: true,
            dateFormat: 'Y-m-dTH:i',
            altInput: true,
            altFormat: 'd/m/Y H:i',
            time_24hr: true,
            onReady: function(_, __, fp) { fp.altInput.className = fp.input.className; }
        }, opts || {}));
    }
    </script>
    @stack('scripts')
</body>
</html>
