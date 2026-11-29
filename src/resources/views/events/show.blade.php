@extends('layouts.app')
@section('title', $event->callsign . ' — ' . config('club.name'))

@push('styles')
<script defer src="{{ config('cdn.htmx.url') }}" integrity="{{ config('cdn.htmx.integrity') }}" crossorigin="anonymous"></script>
@endpush

@section('content')
<div class="max-w-5xl mx-auto px-4 py-10 space-y-6"
     @if($status === 'running' && $canOperate && !$activeSession) x-data="onAirModal()" @keydown.escape.window="closeModal()" @endif>

    {{-- ── Header ──────────────────────────────────────────────────────────── --}}
    <div class="space-y-2">
        <div class="flex items-center gap-3 flex-wrap">
            @if($isOnAir)
                <div class="relative flex h-4 w-4" title="{{ __('app.event.onAirTooltip') }}">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-4 w-4 bg-red-500 shadow-[0_0_10px_rgba(239,68,68,0.8)]"></span>
                </div>
            @elseif($status === 'running')
                <div class="h-4 w-4 rounded-full bg-green-500 shadow-[0_0_6px_rgba(34,197,94,0.6)]" title="{{ __('app.event.idleTooltip') }}"></div>
            @else
                <div class="h-4 w-4 rounded-full bg-gray-300" title="{{ __('app.event.status' . ucfirst($status)) }}"></div>
            @endif
            <h1 class="text-4xl font-bold text-gray-900">{{ $event->callsign }}</h1>
            @if($status === 'running')
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-sm font-medium bg-green-100 text-green-800">{{ __('app.event.statusRunning') }}</span>
            @elseif($status === 'ended')
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-sm font-medium bg-gray-100 text-gray-600">{{ __('app.event.statusEnded') }}</span>
            @else
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-sm font-medium border border-gray-200 text-gray-500">{{ __('app.event.statusPlanned') }}</span>
            @endif

            @if($status === 'running' && $canOperate)
                @if($activeSession)
                    {{-- Currently on air: pulsing badge + QRT --}}
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-sm font-semibold bg-green-100 text-green-800">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-500 opacity-75"></span>
                            <span class="relative inline-flex h-2 w-2 rounded-full bg-green-600"></span>
                        </span>
                        {{ strtoupper($activeSession->band) }} {{ $activeSession->mode }}
                    </span>
                    <form method="POST" action="{{ route('dashboard.session.end') }}">
                        @csrf
                        <input type="hidden" name="event_id" value="{{ $event->id }}">
                        <input type="hidden" name="session_id" value="{{ $activeSession->id }}">
                        <button type="submit"
                                class="inline-flex items-center px-3 py-1.5 rounded-lg text-sm font-semibold bg-red-600 text-white hover:bg-red-700 active:scale-95 transition shadow-sm"
                                onclick="return confirm('{{ addslashes(__('app.session.qrtConfirm')) }}')">
                            QRT
                        </button>
                    </form>
                @else
                    {{-- Go On Air button --}}
                    <button @click="openModal()"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm font-semibold bg-green-600 text-white hover:bg-green-700 active:scale-95 transition shadow-sm">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5.636 5.636a9 9 0 1 0 12.728 0M12 2v10"/>
                        </svg>
                        {{ __('app.session.goOnAir') }}
                    </button>
                @endif
            @endif
        </div>
        @if($event->name)
            <p class="text-xl text-gray-500">{{ $event->name }}</p>
        @endif
        <div class="flex items-center gap-1.5 text-sm text-gray-500">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            {{ $event->start_date->format('d F Y') }} – {{ $event->end_date->format('d F Y') }}
        </div>
    </div>

    {{-- ── Story / About ────────────────────────────────────────────────────── --}}
    @if($event->story)
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-6 py-4 border-b border-gray-100">
                <h2 class="text-base font-semibold text-gray-900">{{ __('app.event.about') }}</h2>
            </div>
            <div class="px-6 py-4 prose prose-sm prose-slate max-w-none text-gray-700">
                @foreach(explode("\n\n", $event->story) as $para)
                    <p>{{ $para }}</p>
                @endforeach
            </div>
        </div>
    @endif

    {{-- ── QRZ.com / External Status (Admin only) ──────────────────────── --}}
    @if(auth()->check() && auth()->user()->isAdmin())
        <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 flex items-start gap-3">
            <svg class="w-5 h-5 text-blue-500 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.826a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
            </svg>
            <div class="space-y-1">
                <h3 class="text-sm font-bold text-blue-900">QRZ.com On-Air Status</h3>
                <p class="text-xs text-blue-700">Display the current status on your QRZ.com profile by adding this image link to your biography:</p>
                <div class="mt-2 flex items-center gap-2">
                    <code class="bg-white border border-blue-200 px-2 py-1 rounded text-[10px] font-mono text-blue-800 select-all">
                        &lt;img src="{{ route('event.status-image', $event->slug) }}" /&gt;
                    </code>
                    <img src="{{ route('event.status-image', $event->slug) }}" alt="Status Preview" class="h-20">
                </div>
            </div>
        </div>
    @endif

    {{-- ── Operator view: Live Sessions list (replaces Gantt + search + diploma for operators) ── --}}
    @if($canOperate)
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-2">
                <span class="relative flex h-3 w-3">
                    @if($liveSessions->isNotEmpty())
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                        <span class="relative inline-flex h-3 w-3 rounded-full bg-red-500"></span>
                    @else
                        <span class="relative inline-flex h-3 w-3 rounded-full bg-gray-300"></span>
                    @endif
                </span>
                <h2 class="text-base font-semibold text-gray-900">{{ __('app.session.liveOperators') }}</h2>
            </div>
            <div class="px-6 py-4">
                @if($liveSessions->isEmpty())
                    <p class="text-sm text-gray-400">{{ __('app.session.liveNone') }}</p>
                @else
                    <div class="divide-y divide-gray-100">
                        @foreach($liveSessions as $ls)
                            <div class="flex items-center justify-between py-3 first:pt-0 last:pb-0">
                                <div class="flex items-center gap-3">
                                    <span class="relative flex h-2 w-2 flex-shrink-0">
                                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                                        <span class="relative inline-flex h-2 w-2 rounded-full bg-green-500"></span>
                                    </span>
                                    <span class="font-mono font-bold text-sm text-gray-900">{{ $ls['callsign'] }}</span>
                                    <span class="text-xs bg-blue-100 text-blue-800 px-2 py-0.5 rounded-full font-semibold">
                                        {{ strtoupper($ls['band']) }} &middot; {{ $ls['mode'] }}
                                    </span>
                                </div>
                                <div class="text-xs text-gray-400 font-mono tabular-nums">
                                    {{ __('app.session.onAirSince') }} {{ $ls['started_at']->format('H:i') }} UTC
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif

    {{-- ── Band Activity (Gantt chart) — non-operator logged-in users only ── --}}
    @auth
    @if(!$canOperate && ($status === 'running' || $sessions->isNotEmpty()))
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm" x-data="bandGantt()">

        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
            <h2 class="text-base font-semibold text-gray-900">{{ __('app.session.bandActivity') }}</h2>
            <div class="flex items-center gap-2" x-show="days.length > 0">
                <button @click="goBack()" :disabled="!canBack"
                        class="w-8 h-8 flex items-center justify-center rounded border border-gray-200 text-gray-500 hover:bg-gray-50 disabled:opacity-30 disabled:cursor-not-allowed transition">
                    &#8592;
                </button>
                <span class="text-sm font-medium min-w-[9rem] text-center tabular-nums" x-text="dateLabel"></span>
                <button @click="goForward()" :disabled="!canForward"
                        class="w-8 h-8 flex items-center justify-center rounded border border-gray-200 text-gray-500 hover:bg-gray-50 disabled:opacity-30 disabled:cursor-not-allowed transition">
                    &#8594;
                </button>
            </div>
        </div>

        <div class="px-6 py-4">
            <template x-if="days.length === 0">
                <p class="text-sm text-gray-400">{{ __('app.session.noActivityYet') }}</p>
            </template>
            <template x-if="days.length > 0">
                <div class="overflow-x-auto">
                    <div style="min-width:640px">
                        {{-- Hour labels --}}
                        <div class="flex">
                            <div class="w-14 shrink-0"></div>
                            <div class="flex-1 flex">
                                <template x-for="h in 24" :key="h">
                                    <div class="flex-1 text-center text-[10px] text-gray-400 font-mono"
                                         x-text="String(h-1).padStart(2,'0')"></div>
                                </template>
                            </div>
                        </div>

                        {{-- Band rows --}}
                        <template x-for="band in bands" :key="band">
                            <div class="flex border-t border-gray-100">
                                <div class="w-14 shrink-0 text-xs font-mono font-semibold text-gray-600 flex items-center px-1"
                                     x-text="band"></div>
                                <div class="flex-1 relative bg-gray-50/40"
                                     :style="`height:${getLaneCount(band) * 22 + 4}px`">
                                    {{-- Hour grid lines --}}
                                    <template x-for="h in 24" :key="'g'+h">
                                        <div class="absolute top-0 bottom-0 border-l border-gray-100"
                                             :style="`left:${(h-1)/24*100}%`"></div>
                                    </template>
                                    {{-- Now marker --}}
                                    <template x-if="isToday">
                                        <div class="absolute top-0 bottom-0 w-0.5 bg-red-400 z-20"
                                             :style="`left:${nowPct}%`"></div>
                                    </template>
                                    {{-- Session bars (stacked in lanes when overlapping) --}}
                                    <template x-for="bar in getBars(band)" :key="bar.key">
                                        <div class="absolute rounded-sm text-white text-[10px] leading-tight px-1 truncate flex items-center cursor-default z-10"
                                             :style="`left:${bar.left}%;width:${bar.width}%;top:${bar.lane * 22 + 2}px;height:20px;background:${bar.color}`"
                                             :class="bar.active && 'ring-1 ring-white'"
                                             :title="bar.tooltip">
                                            <span x-text="bar.label" class="truncate"></span>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        {{-- Mode legend --}}
        <div class="px-6 pb-4" x-show="usedModes.length > 0">
            <div class="flex flex-wrap gap-3">
                <template x-for="[mode, color] in usedModes" :key="mode">
                    <span class="inline-flex items-center gap-1 text-[10px] text-gray-500">
                        <span class="w-3 h-2 rounded-sm inline-block" :style="`background:${color}`"></span>
                        <span x-text="mode"></span>
                    </span>
                </template>
            </div>
        </div>
    </div>
    @endif
    @endauth

    {{-- ── Callsign Search (guests + non-operator users only) ──────────────── --}}
    @if(!$canOperate)
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-2">
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
            <h2 class="text-base font-semibold text-gray-900">{{ __('app.event.checkContacts') }}</h2>
        </div>
        <div class="px-6 py-4">
            <p class="text-sm text-gray-500 mb-4">
                {{ __('app.event.searchDescription', ['callsign' => $event->callsign]) }}
            </p>

            {{-- Search form — HTMX posts to /search and swaps in #search-results --}}
            <form id="search-form"
                  hx-get="{{ route('search') }}?event_id={{ $event->id }}"
                  hx-include="#search-form"
                  hx-target="#search-results"
                  hx-swap="innerHTML"
                  hx-trigger="submit"
                  hx-indicator="#search-spinner"
                  class="flex gap-2">
                <input type="text" name="callsign" id="callsign-input"
                       placeholder="{{ __('app.event.searchPlaceholder') }}"
                       minlength="3" required
                       class="flex-1 rounded-md border border-gray-300 px-3 py-2 text-sm uppercase tracking-widest
                              focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                <button type="submit"
                        class="relative inline-flex items-center justify-center px-4 py-2 bg-blue-700 text-white rounded-md text-sm font-medium hover:bg-blue-800 transition min-w-[90px]">
                    <span id="search-spinner" class="htmx-indicator absolute">
                        <svg class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                        </svg>
                    </span>
                    <span>{{ __('app.event.search') }}</span>
                </button>
            </form>

            {{-- Results injected here by HTMX --}}
            <div id="search-results" class="mt-4"></div>
        </div>
    </div>

    {{-- ── SWL Cabrillo Upload ───────────────────────────────────────────────── --}}
    <div x-data="{
            open: false,
            loading: false,
            result: null,
            error: null,
            openModal()  { this.open = true; this.result = null; this.error = null; },
            closeModal() { this.open = false; },
            async submit(e) {
                this.loading = true; this.error = null;
                try {
                    const resp = await fetch('{{ route('event.swl-cabrillo', $event->slug) }}', {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: new FormData(e.target),
                    });
                    const json = await resp.json();
                    if (!resp.ok) { this.error = json.message || 'Upload failed.'; }
                    else { this.result = json; e.target.reset(); }
                } catch (err) {
                    this.error = err.message;
                } finally {
                    this.loading = false;
                }
            }
        }"
         @keydown.escape.window="closeModal()">

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-6 py-4 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                    </svg>
                    <h2 class="text-base font-semibold text-gray-900">{{ __('app.event.swlUploadTitle') }}</h2>
                </div>
                <button @click="openModal()"
                        class="inline-flex items-center gap-1.5 px-4 py-2 bg-purple-600 text-white rounded-lg text-sm font-medium hover:bg-purple-700 transition">
                    {{ __('app.event.swlUploadBtn') }}
                </button>
            </div>
            <div class="px-6 pb-4">
                <p class="text-sm text-gray-500">{{ __('app.event.swlUploadDesc') }}</p>
            </div>
        </div>

        {{-- Modal --}}
        <div x-show="open" x-cloak
             class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4"
             @click.self="closeModal()">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-4"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 scale-95"
                 x-transition:enter-end="opacity-100 scale-100">

                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-gray-900">{{ __('app.event.swlUploadTitle') }}</h2>
                    <button @click="closeModal()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
                </div>

                {{-- Success result --}}
                <template x-if="result">
                    <div class="space-y-3">
                        <div class="bg-green-50 border border-green-200 rounded-lg p-4 space-y-1.5">
                            <p class="text-sm font-semibold text-green-800"
                               x-text="'{{ __('app.event.swlUploadFor') }}'.replace(':call', result.swl_call)"></p>
                            <p class="text-sm text-gray-700"
                               x-text="`${result.matched} {{ __('app.event.swlUploadMatched') }}`"></p>
                            <template x-if="result.rejected > 0">
                                <p class="text-sm text-amber-600"
                                   x-text="`${result.rejected} {{ __('app.event.swlUploadRejected') }}`"></p>
                            </template>
                            <template x-if="result.skipped > 0">
                                <p class="text-sm text-gray-400"
                                   x-text="`${result.skipped} {{ __('app.event.swlUploadSkipped') }}`"></p>
                            </template>
                        </div>
                        <button @click="result = null"
                                class="text-sm text-purple-600 hover:text-purple-800 underline">
                            {{ __('app.event.swlUploadAnother') }}
                        </button>
                    </div>
                </template>

                {{-- Form (hidden after successful upload) --}}
                <template x-if="!result">
                    <form @submit.prevent="submit($event)" class="space-y-4">
                        <template x-if="error">
                            <div class="bg-red-50 border border-red-200 rounded-lg p-3">
                                <p class="text-sm text-red-700" x-text="error"></p>
                            </div>
                        </template>
                        <div class="bg-blue-50 border border-blue-200 rounded-lg p-3">
                            <p class="text-xs text-blue-800">{{ __('app.event.swlUploadInfo', ['callsign' => $event->callsign]) }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.event.swlUploadFile') }}</label>
                            <input type="file" name="file" accept=".cbr,.log,.txt" required
                                   class="block w-full text-sm text-gray-500
                                          file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0
                                          file:text-sm file:font-semibold file:bg-purple-50 file:text-purple-700
                                          hover:file:bg-purple-100 cursor-pointer">
                        </div>
                        <button type="submit" :disabled="loading"
                                class="w-full py-2 px-4 bg-purple-600 text-white rounded-lg text-sm font-semibold hover:bg-purple-700 disabled:opacity-50 disabled:cursor-not-allowed transition">
                            <span x-show="!loading">{{ __('app.event.swlUploadSubmit') }}</span>
                            <span x-show="loading" x-cloak>{{ __('app.event.swlUploadUploading') }}</span>
                        </button>
                    </form>
                </template>

            </div>
        </div>
    </div>

    {{-- ── Diploma Conditions (guests + non-operator users only) ────────────── --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-6 py-4 border-b border-gray-100">
            <h2 class="text-base font-semibold text-gray-900">{{ __('app.event.requirements') }}</h2>
        </div>
        <div class="px-6 py-4 space-y-4">
            @php
                $hasConditions =
                    !empty($conditions['minQsos']) ||
                    !empty($conditions['modes']) ||
                    !empty($conditions['bands']);
            @endphp

            @if(!$hasConditions)
                <p class="text-sm text-gray-400">{{ __('app.event.notConfigured') }}</p>
            @else
                @if(!empty($conditions['minQsos']))
                    <div>
                        <p class="font-medium text-gray-800">{{ __('app.event.minQsos') }}</p>
                        <p class="text-sm text-gray-500">{{ __('app.event.minQsosDesc', ['count' => $conditions['minQsos']]) }}</p>
                    </div>
                @endif

                @if(!empty($conditions['modes']))
                    <div>
                        <p class="font-medium text-gray-800 mb-2">{{ __('app.event.modeReq') }}</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach($conditions['modes'] as $mode => $count)
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs border border-gray-200 text-gray-600">
                                    {{ $mode }}: {{ $count }} QSOs
                                </span>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if(!empty($conditions['bands']))
                    <div>
                        <p class="font-medium text-gray-800 mb-2">{{ __('app.event.bandReq') }}</p>
                        @foreach($conditions['bands'] as $band => $modes)
                            <div class="mb-2">
                                <p class="text-sm font-medium text-gray-500">{{ $band }}</p>
                                <div class="flex flex-wrap gap-1 mt-1">
                                    @foreach($modes as $mode => $count)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs bg-gray-100 text-gray-600">
                                            {{ $mode }}: {{ $count }}
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if(!empty($conditions['countingRules']['maxPerBandMode']))
                    <div>
                        <p class="font-medium text-gray-800">{{ __('app.event.countingRule') }}</p>
                        <p class="text-sm text-gray-500">
                            {{ __('app.event.countingRuleDesc', ['count' => $conditions['countingRules']['maxPerBandMode']]) }}
                        </p>
                    </div>
                @endif

                <div class="pt-2 border-t border-gray-100">
                    <p class="font-medium text-indigo-900">{{ __('app.event.awardAvailable') ?? 'Awards' }}</p>
                    <p class="text-sm text-indigo-700/70 mt-0.5">
                        {{ __('app.event.awardDesc') ?? 'A diploma PDF is available for download once you meet the requirements above. Search for your callsign to check your eligibility.' }}
                    </p>
                </div>
            @endif
        </div>
    </div>
    @endif

    {{-- ── Admin shortcut ──────────────────────────────────────────────────────── --}}
    @auth
        @if(auth()->user()->isAdmin())
            <div class="flex gap-3 text-sm">
                <a href="{{ route('admin.index') }}"
                   class="text-indigo-600 hover:underline">
                    {{ __('app.event.adminPanel') }}
                </a>
                <a href="{{ route('admin.events.adif', $event->id) }}"
                   class="text-indigo-600 hover:underline">
                    {{ __('app.event.exportAdif') }}
                </a>
            </div>
        @endif
    @endauth

    {{-- ── Back link ───────────────────────────────────────────────────────── --}}
    <a href="{{ route('home') }}" class="text-sm text-gray-400 hover:text-gray-600 hover:underline">
        ← {{ __('app.event.back') }}
    </a>

    {{-- ── Go On Air modal ─────────────────────────────────────────────────── --}}
    @if($status === 'running' && $canOperate && !$activeSession)
    <div x-show="show" x-cloak
         class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4"
         @click.self="closeModal()">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm p-6 space-y-5"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100">

            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-base font-bold text-gray-900">{{ __('app.session.goOnAir') }}</h2>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $event->callsign }}</p>
                </div>
                <button @click="closeModal()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
            </div>

            @if($errors->any())
                <div class="p-3 bg-red-50 border border-red-200 rounded-lg">
                    @foreach($errors->all() as $error)
                        <p class="text-xs text-red-700 font-medium">{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('dashboard.session.start') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="event_id" value="{{ $event->id }}">

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.session.band') }}</label>
                    <div class="grid grid-cols-4 gap-1.5">
                        <template x-for="b in availableBands" :key="b">
                            <label class="cursor-pointer">
                                <input type="radio" name="band" :value="b" class="sr-only peer" required
                                       @change="selectBand(b)">
                                <span class="block text-center px-1 py-1.5 rounded-lg border border-gray-200 text-xs font-mono font-semibold text-gray-600
                                             peer-checked:bg-blue-600 peer-checked:text-white peer-checked:border-blue-600
                                             hover:border-blue-300 transition cursor-pointer"
                                      x-text="b"
                                      :class="selectedBand === b ? 'bg-blue-600 text-white border-blue-600' : ''">
                                </span>
                            </label>
                        </template>
                    </div>
                </div>

                {{-- Mode tiles --}}
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.session.mode') }}</label>
                    <template x-if="!selectedBand">
                        <p class="text-xs text-gray-400 italic">{{ __('app.session.selectBandFirst') }}</p>
                    </template>
                    <template x-if="selectedBand">
                        <div class="grid grid-cols-4 gap-1.5">
                            <template x-for="m in availableModes" :key="m">
                                <label class="cursor-pointer">
                                    <input type="radio" name="mode" :value="m" class="sr-only peer" required>
                                    <span class="block text-center px-1 py-1.5 rounded-lg border border-gray-200 text-xs font-semibold text-gray-600
                                                 peer-checked:bg-blue-600 peer-checked:text-white peer-checked:border-blue-600
                                                 hover:border-blue-300 transition cursor-pointer"
                                             x-text="m">
                                    </span>
                                </label>
                            </template>
                        </div>
                    </template>
                </div>

                <button type="submit"
                        class="w-full flex items-center justify-center gap-2 py-3 bg-green-600 text-white rounded-xl text-sm font-bold hover:bg-green-700 active:scale-95 transition shadow-md">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <polygon points="5 3 19 12 5 21 5 3"/>
                    </svg>
                    {{ __('app.session.startSession') }}
                </button>
            </form>
        </div>
    </div>
    @endif

</div>
@endsection

@push('scripts')
<script>
function bandGantt() {
    const IARU = ['160m','80m','60m','40m','30m','20m','17m','15m','12m','10m','6m','2m','70cm','13cm'];
    const MODE_COLORS = {
        CW:'#3b82f6', SSB:'#22c55e', USB:'#4ade80', LSB:'#10b981',
        FT8:'#9333ea', FT4:'#4f46e5', RTTY:'#f97316', PSK31:'#ec4899',
        DIGI:'#f43f5e', FM:'#14b8a6', AM:'#eab308',
    };
    const sessions  = @json($sessions);
    const allowedBM = @json($event->allowed_bands_modes ?? []);
    const allowedKeys = Object.keys(allowedBM);

    return {
        days: [], dayIdx: 0, bands: [], nowPct: 0, _iv: null,

        get selectedDay() { return this.days[this.dayIdx] || ''; },
        get canBack()     { return this.dayIdx > 0; },
        get canForward()  { return this.dayIdx < this.days.length - 1; },
        get isToday()     { return this.selectedDay === new Date().toISOString().slice(0,10); },
        get dateLabel() {
            if (!this.selectedDay) return '';
            const t = new Date().toISOString().slice(0,10);
            return this.selectedDay === t ? this.selectedDay + ' (today)' : this.selectedDay;
        },
        get usedModes() {
            const s = new Set(sessions.map(x => x.mode));
            return [...s].sort().map(m => [m, MODE_COLORS[m] || '#9ca3af']);
        },

        init() {
            const daySet = new Set();
            for (const s of sessions) {
                daySet.add(new Date(s.start).toISOString().slice(0,10));
                daySet.add(new Date(s.end).toISOString().slice(0,10));
            }
            this.days = [...daySet].sort();
            this.dayIdx = Math.max(0, this.days.length - 1);

            const sessionBands = new Set(sessions.map(s => s.band));
            if (allowedKeys.length > 0) {
                this.bands = IARU.filter(b => allowedKeys.includes(b));
                for (const b of sessionBands) { if (!this.bands.includes(b)) this.bands.push(b); }
            } else {
                this.bands = IARU.filter(b => sessionBands.has(b));
            }

            this.updateNow();
            this._iv = setInterval(() => this.updateNow(), 60000);
        },

        destroy() { if (this._iv) clearInterval(this._iv); },

        updateNow() {
            const d = new Date();
            this.nowPct = (d.getUTCHours() + d.getUTCMinutes() / 60) / 24 * 100;
        },

        goBack()    { if (this.canBack)    { this.dayIdx--; this._barsCache = {}; } },
        goForward() { if (this.canForward) { this.dayIdx++; this._barsCache = {}; } },

        _barsCache: {},

        _computeBars(band) {
            if (!this.selectedDay) return [];
            const dayStart = new Date(this.selectedDay + 'T00:00:00Z').getTime();
            const dayEnd   = dayStart + 86400000;
            const now      = Date.now();

            const bars = sessions
                .filter(s => s.band === band && s.start < dayEnd && (s.active ? now : s.end) > dayStart)
                .map((s, i) => {
                    const sEnd = s.active ? now : s.end;
                    const cs   = Math.max(s.start, dayStart);
                    const ce   = Math.min(sEnd, dayEnd);
                    const left  = (cs - dayStart) / 86400000 * 100;
                    const width = Math.max((ce - cs) / 86400000 * 100, 0.4);
                    const t0 = new Date(s.start).toISOString().slice(11,16);
                    const t1 = s.active ? 'now' : new Date(s.end).toISOString().slice(11,16);

                    return {
                        key: band + '-' + i + '-' + s.start,
                        left, width, _cs: cs, _ce: ce,
                        color:   MODE_COLORS[s.mode] || '#9ca3af',
                        label:   s.band + ' ' + s.mode + ' ' + s.callsign,
                        tooltip: s.callsign + ' · ' + s.band + ' · ' + s.mode + ' • ' + t0 + '–' + t1 + ' UTC',
                        active:  s.active,
                        lane:    0,
                    };
                });

            // Assign lanes — greedy: place each bar in the first lane without overlap
            const lanes = []; // lanes[i] = end-ms of last bar in that lane
            for (const bar of bars) {
                let placed = false;
                for (let l = 0; l < lanes.length; l++) {
                    if (bar._cs >= lanes[l]) {
                        bar.lane = l;
                        lanes[l] = bar._ce;
                        placed = true;
                        break;
                    }
                }
                if (!placed) {
                    bar.lane = lanes.length;
                    lanes.push(bar._ce);
                }
            }
            return bars;
        },

        getBars(band) {
            const key = this.selectedDay + ':' + band;
            if (!this._barsCache[key]) this._barsCache[key] = this._computeBars(band);
            return this._barsCache[key];
        },

        getLaneCount(band) {
            const bars = this.getBars(band);
            if (bars.length === 0) return 1;
            return Math.max(...bars.map(b => b.lane)) + 1;
        },
    };
}

@if($status === 'running' && $canOperate && !$activeSession)
function onAirModal() {
    const ALL_BANDS  = @json($allBands);
    const ALL_MODES  = @json($allModes);
    const allowedMap = @json($event->allowed_bands_modes ?? []);
    const keys       = Object.keys(allowedMap);

    return {
        show:           @json($errors->any()),
        availableBands: keys.length > 0 ? ALL_BANDS.filter(b => keys.includes(b)) : ALL_BANDS,
        availableModes: [],
        selectedBand:   null,

        openModal()  { this.show = true; },
        closeModal() { this.show = false; },

        selectBand(band) {
            this.selectedBand = band;
            const allowed = allowedMap[band];
            this.availableModes = (allowed && allowed.length > 0)
                ? ALL_MODES.filter(m => allowed.includes(m))
                : ALL_MODES;
        },

    };
}
@endif

const _t = {
    noContacts:          '{{ __('app.event.noContacts') }}',
    eligible:            '{{ __('app.event.eligible') }}',
    notEligible:         '{{ __('app.event.notEligible') }}',
    swlDiplomaSection:   '{{ __('app.event.swlDiplomaSection') }}',
    swlEligible:         '{{ __('app.event.swlEligible') }}',
    swlNotEligible:      '{{ __('app.event.swlNotEligible') }}',
    downloadSwlDiploma:  '{{ __('app.event.downloadSwlDiploma') }}',
    selectDiplomas:      '{{ __('app.event.selectDiplomas') }}',
    downloadSelected:    '{{ __('app.event.downloadSelected') }}',
    band:        '{{ __('app.logbook.band') }}',
    total:       '{{ __('app.event.total') }}',
    totalValid:  '{{ __('app.event.totalValid') }}',
    operatorType: {
        sameDxccSameContinent:      '{{ __('app.event.operatorTypeSameDxcc') }}',
        sameContinentDifferentDxcc: '{{ __('app.event.operatorTypeSameCont') }}',
        differentContinent:         '{{ __('app.event.operatorTypeDx') }}',
        sameContinent:              '{{ __('app.event.operatorTypeSameCont') }}',
        default:                    '{{ __('app.event.operatorTypeDefault') }}',
    },
};

// Allowed bands/modes for this event: {"20m":["SSB","FT8"], ...}
// Empty object means no filter configured.
const _allowed = @json($event->allowed_bands_modes ?? []);

// HF + lower VHF bands (160m → 4m)
const IARU_BAND_ORDER = [
    '160m','80m','60m','40m','30m','20m','17m','15m','12m','10m','6m','4m','2m','70cm','13cm'
];

// Override HTMX to handle JSON response manually
document.body.addEventListener('htmx:beforeSwap', function (e) {
    if (e.detail.target.id !== 'search-results') return;
    try {
        const data = JSON.parse(e.detail.xhr.responseText);
        e.detail.shouldSwap = true;
        e.detail.serverResponse = renderResults(data);
    } catch (_) {}
});

function renderResults(data) {
    if (data.error) return `<p class="text-sm text-red-600">${data.error}</p>`;

    let html = '';

    // Diploma eligibility banner
    if (data.diploma) {
        const op       = data.diploma.operator_type || 'default';
        const opLabel  = _t.operatorType[op] ?? op;
        const isDx     = op === 'differentContinent';
        const isNamed  = op !== 'default';

        const color = data.diploma.eligible
            ? 'bg-green-50 border-green-200 text-green-800'
            : (data.count === 0
                ? 'bg-blue-50 border-blue-200 text-blue-800'
                : 'bg-yellow-50 border-yellow-200 text-yellow-800');
        const label = data.diploma.eligible ? _t.eligible : _t.notEligible;

        // Operator-type badge (only shown when a specific criteria was matched)
        const opBadge = isNamed
            ? `<span class="ml-2 inline-block text-xs font-semibold px-1.5 py-0.5 rounded" style="background:rgba(0,0,0,.07)">${opLabel}</span>`
            : '';

        let downloadBtn = '';
        if (data.diploma.eligible) {
            const callsign   = data.callsign || document.getElementById('callsign-input').value.toUpperCase();
            const baseUrl    = `{{ route('event.diploma-pdf', $event->slug) }}?callsign=${encodeURIComponent(callsign)}`;
            const modes      = data.eligible_modes || [];
            const dlIcon     = `<svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>`;

            if (modes.length <= 1) {
                // Single eligible mode — plain download link (backward-compatible)
                const modeParam = modes.length === 1 ? `&mode=${encodeURIComponent(modes[0])}` : '';
                downloadBtn = `<div class="mt-2">
                    <a href="${baseUrl}${modeParam}" class="inline-flex items-center gap-1.5 px-4 py-2 bg-green-600 text-white rounded-md text-sm font-bold hover:bg-green-700 transition shadow-sm">
                        ${dlIcon}
                        {{ __('app.event.downloadDiploma') }}
                    </a>
                </div>`;
            } else {
                // Multiple eligible modes — checkbox selector
                const checkboxes = modes.map(m =>
                    `<label class="flex items-center gap-2 cursor-pointer select-none">
                        <input type="checkbox" value="${m}" checked
                               class="diploma-mode-cb w-4 h-4 rounded border-green-400 text-green-600 focus:ring-green-500">
                        <span class="font-medium">${m}</span>
                    </label>`
                ).join('');

                downloadBtn = `<div class="mt-3 space-y-1.5" data-diploma-selector data-base-url="${baseUrl}">
                    <p class="text-xs font-semibold uppercase tracking-wide opacity-70 mb-1">{{ __('app.event.selectDiplomas') }}</p>
                    ${checkboxes}
                    <div class="pt-1">
                        <button onclick="downloadSelectedDiplomas(this)"
                                class="inline-flex items-center gap-1.5 px-4 py-2 bg-green-600 text-white rounded-md text-sm font-bold hover:bg-green-700 transition shadow-sm">
                            ${dlIcon}
                            {{ __('app.event.downloadSelected') }}
                        </button>
                    </div>
                </div>`;
            }
        }

        html += `<div class="mb-4 rounded-md border px-4 py-3 text-sm ${color}">
            <span class="font-semibold">${label}</span>${opBadge}
            <span class="ml-2 opacity-75">${data.diploma.progress}</span>
            ${downloadBtn}
        </div>`;
    }

    // SWL diploma eligibility banner
    if (data.swl_diploma) {
        const swl        = data.swl_diploma;
        const callsign   = data.callsign || document.getElementById('callsign-input').value.toUpperCase();
        const swlColor   = swl.eligible
            ? 'bg-purple-50 border-purple-200 text-purple-800'
            : 'bg-gray-50 border-gray-200 text-gray-700';
        const swlLabel   = swl.eligible ? _t.swlEligible : _t.swlNotEligible;
        const dlIcon     = `<svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>`;

        let swlDownloadBtn = '';
        if (swl.eligible) {
            const swlBaseUrl = `{{ route('event.diploma-pdf', $event->slug) }}?type=swl&callsign=${encodeURIComponent(callsign)}`;
            const modes      = data.swl_eligible_modes || [];

            if (modes.length <= 1) {
                const modeParam = modes.length === 1 ? `&mode=${encodeURIComponent(modes[0])}` : '';
                swlDownloadBtn = `<div class="mt-2">
                    <a href="${swlBaseUrl}${modeParam}" class="inline-flex items-center gap-1.5 px-4 py-2 bg-purple-600 text-white rounded-md text-sm font-bold hover:bg-purple-700 transition shadow-sm">
                        ${dlIcon}
                        ${_t.downloadSwlDiploma}
                    </a>
                </div>`;
            } else {
                const checkboxes = modes.map(m =>
                    `<label class="flex items-center gap-2 cursor-pointer select-none">
                        <input type="checkbox" value="${m}" checked
                               class="swl-diploma-mode-cb w-4 h-4 rounded border-purple-400 text-purple-600 focus:ring-purple-500">
                        <span class="font-medium">${m}</span>
                    </label>`
                ).join('');

                swlDownloadBtn = `<div class="mt-3 space-y-1.5" data-swl-diploma-selector data-base-url="${swlBaseUrl}">
                    <p class="text-xs font-semibold uppercase tracking-wide opacity-70 mb-1">${_t.selectDiplomas}</p>
                    ${checkboxes}
                    <div class="pt-1">
                        <button onclick="downloadSelectedSwlDiplomas(this)"
                                class="inline-flex items-center gap-1.5 px-4 py-2 bg-purple-600 text-white rounded-md text-sm font-bold hover:bg-purple-700 transition shadow-sm">
                            ${dlIcon}
                            ${_t.downloadSelected}
                        </button>
                    </div>
                </div>`;
            }
        }

        html += `<div class="mb-4 rounded-md border px-4 py-3 text-sm ${swlColor}">
            <div class="flex items-center gap-2 mb-1">
                <span class="text-xs font-bold uppercase tracking-wide bg-purple-200 text-purple-800 px-1.5 py-0.5 rounded">${_t.swlDiplomaSection}</span>
            </div>
            <span class="font-semibold">${swlLabel}</span>
            <span class="ml-2 opacity-75">${swl.progress}</span>
            ${swlDownloadBtn}
        </div>`;
    }

    // No QSOs — show requirement hint then stop (matrix table has nothing to show).
    // Skip the "no contacts" message when SWL entries were found (SWL block already explains).
    if (data.count === 0) {
        if (!data.swl_diploma) {
            html += `<p class="text-sm text-gray-400">${_t.noContacts}</p>`;
        }
        if (data.swl_matrix && Object.keys(data.swl_matrix).length > 0) {
            html += renderMatrixTable(data.swl_matrix, 'SWL ', (data.swl_diploma && data.swl_diploma.max_per_band_mode) || 0);
        }
        return html;
    }

    html += renderMatrixTable(data.matrix, '', (data.diploma && data.diploma.max_per_band_mode) || 0);

    if (data.swl_matrix && Object.keys(data.swl_matrix).length > 0) {
        html += `<p class="mt-4 mb-1 text-xs font-semibold text-purple-700 uppercase tracking-wide">SWL Observations</p>`;
        html += renderMatrixTable(data.swl_matrix, 'SWL ', (data.swl_diploma && data.swl_diploma.max_per_band_mode) || 0);
    }

    return html;
}

// Renders a band/mode matrix table from a raw {band: {mode: count}} object.
// modePrefix is prepended to each mode label row ('' for QSO, 'SWL ' for SWL observations).
// maxPerBandMode caps counts per cell when active (0 = no cap).
function renderMatrixTable(matrix, modePrefix, maxPerBandMode) {
    const PHONE_CATS  = new Set(['SSB', 'LSB', 'USB', 'AM', 'FM']);
    const CW_CATS     = new Set(['CW']);
    const BEACON_CATS = new Set(['WSPR']);
    const modeCategory = m => CW_CATS.has(m) ? 'CW' : PHONE_CATS.has(m) ? 'Phone' : 'Digital';

    const hasFilter = Object.keys(_allowed).length > 0;

    const catMatrix = {};
    for (const [band, rawModes] of Object.entries(matrix)) {
        catMatrix[band] = {};
        for (const [rawMode, cnt] of Object.entries(rawModes)) {
            if (BEACON_CATS.has(rawMode)) continue;
            const cat = modeCategory(rawMode);
            catMatrix[band][cat] = (catMatrix[band][cat] || 0) + cnt;
        }
    }

    const CAT_ORDER = ['CW', 'Phone', 'Digital'];
    const modeSet   = new Set();
    if (hasFilter) {
        for (const b of Object.keys(_allowed)) for (const m of (_allowed[b] || [])) modeSet.add(modeCategory(m));
    } else {
        for (const b of Object.keys(matrix)) for (const m of Object.keys(matrix[b])) modeSet.add(modeCategory(m));
    }
    const modes = CAT_ORDER.filter(c => modeSet.has(c));

    const isBandAllowed = b => !hasFilter || !!_allowed[b];
    const isCellAllowed = (band, cat) => !hasFilter || (!!_allowed[band] && _allowed[band].some(m => modeCategory(m) === cat));

    const cap = n => maxPerBandMode ? Math.min(n, maxPerBandMode) : n;

    const bandTotals      = {};
    const bandValidTotals = {};
    const rowTotals       = {};
    let grandTotal        = 0;
    let validGrandTotal   = 0;

    for (const mode of modes) {
        rowTotals[mode] = 0;
        for (const band of IARU_BAND_ORDER) {
            if (!isCellAllowed(band, mode)) continue;
            const raw   = (catMatrix[band] || {})[mode] || 0;
            const valid = cap(raw);
            rowTotals[mode]       += raw;
            bandTotals[band]       = (bandTotals[band]      || 0) + raw;
            bandValidTotals[band]  = (bandValidTotals[band] || 0) + valid;
            grandTotal            += raw;
            validGrandTotal       += valid;
        }
    }

    const pct = n => grandTotal > 0 ? Math.round(n / grandTotal * 100) : 0;

    const thBg    = 'background:#d1d1d1';
    const hatchBg = 'background:repeating-linear-gradient(45deg,#d4d4d4 0px,#d4d4d4 1px,white 1px,white 7px)';

    let out = `<div class="overflow-auto rounded border border-gray-300 mt-1">
        <table class="text-sm border-collapse w-full">
            <thead>
                <tr>
                    <th class="px-4 py-2 text-left text-xs font-semibold tracking-wider uppercase text-gray-700 border-r border-gray-300 sticky left-0 z-10" style="${thBg}">Mode</th>`;

    for (const band of IARU_BAND_ORDER) {
        out += `<th class="px-2 py-2 text-center text-xs font-semibold tracking-wider uppercase text-gray-700 border-r border-gray-300 whitespace-nowrap" style="${thBg}">${band}</th>`;
    }

    out += `<th class="px-4 py-2 text-center text-xs font-semibold tracking-wider uppercase text-gray-700 whitespace-nowrap" style="${thBg}">${_t.total}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">`;

    for (const mode of modes) {
        const rowTotal = rowTotals[mode];

        out += `<tr class="bg-white">
            <td class="px-4 py-2 font-mono font-medium text-gray-800 border-r border-gray-200 sticky left-0 bg-white">${modePrefix}${mode}</td>`;

        for (const band of IARU_BAND_ORDER) {
            if (!isBandAllowed(band)) {
                out += `<td class="border-r border-gray-200" style="${hatchBg}"></td>`;
            } else if (!isCellAllowed(band, mode)) {
                out += `<td class="px-2 py-2 text-center text-gray-300 border-r border-gray-200">·</td>`;
            } else {
                const count = (catMatrix[band] || {})[mode] || 0;
                out += count > 0
                    ? `<td class="px-2 py-2 text-center font-semibold text-gray-900 border-r border-gray-200">${count}</td>`
                    : `<td class="px-2 py-2 text-center text-gray-300 border-r border-gray-200">—</td>`;
            }
        }

        out += rowTotal > 0
            ? `<td class="px-4 py-2 text-center whitespace-nowrap border-l border-gray-300 font-semibold text-gray-900">${rowTotal} <span class="font-normal text-gray-400 text-xs">(${pct(rowTotal)}%)</span></td>`
            : `<td class="px-4 py-2 text-center border-l border-gray-300 text-gray-300">—</td>`;

        out += `</tr>`;
    }

    const hasCountingReduction = validGrandTotal < grandTotal;
    const totalLabel = hasCountingReduction ? _t.totalValid : _t.total;

    const validTotalCell = (valid, raw) => {
        if (!hasCountingReduction) return raw > 0 ? `${raw}` : '0';
        if (raw === 0) return '0';
        return valid < raw
            ? `<span class="font-bold">${valid}</span><span class="text-gray-500 font-normal">/${raw}</span>`
            : `${raw}`;
    };

    out += `<tr>
        <td class="px-4 py-2 text-xs font-semibold tracking-wider uppercase text-gray-600 border-r border-gray-300 sticky left-0 whitespace-nowrap" style="${thBg}">${totalLabel}</td>`;

    for (const band of IARU_BAND_ORDER) {
        const raw   = isBandAllowed(band) ? (bandTotals[band]      || 0) : 0;
        const valid = isBandAllowed(band) ? (bandValidTotals[band] || 0) : 0;
        const cell  = validTotalCell(valid, raw);
        out += `<td class="px-2 py-2 text-center font-semibold text-gray-700 border-r border-gray-300 whitespace-nowrap" style="${thBg}">${cell}</td>`;
    }

    const grandCell = validTotalCell(validGrandTotal, grandTotal);
    out += `<td class="px-4 py-2 text-center font-bold text-gray-900 border-l border-gray-300 whitespace-nowrap" style="${thBg}">${grandCell}</td>
    </tr>`;

    out += `</tbody></table></div>`;
    return out;
}

// Triggered by the "Download Selected" button in the multi-mode diploma selector.
// Uses hidden iframes so the browser's popup blocker doesn't interfere —
// Content-Disposition: attachment on the server side turns each iframe load
// into a file download without opening a new window.
function downloadSelectedDiplomas(btn) {
    const container = btn.closest('[data-diploma-selector]');
    const baseUrl   = container.dataset.baseUrl;
    const checked   = [...container.querySelectorAll('.diploma-mode-cb:checked')];
    if (checked.length === 0) return;
    checked.forEach((cb, i) => {
        setTimeout(() => {
            const iframe = document.createElement('iframe');
            iframe.style.cssText = 'display:none;width:0;height:0;border:none;position:absolute;';
            iframe.src = `${baseUrl}&mode=${encodeURIComponent(cb.value)}`;
            document.body.appendChild(iframe);
            setTimeout(() => iframe.remove(), 10000);
        }, i * 1500);
    });
}

function downloadSelectedSwlDiplomas(btn) {
    const container = btn.closest('[data-swl-diploma-selector]');
    const baseUrl   = container.dataset.baseUrl;
    const checked   = [...container.querySelectorAll('.swl-diploma-mode-cb:checked')];
    if (checked.length === 0) return;
    checked.forEach((cb, i) => {
        setTimeout(() => {
            const iframe = document.createElement('iframe');
            iframe.style.cssText = 'display:none;width:0;height:0;border:none;position:absolute;';
            iframe.src = `${baseUrl}&mode=${encodeURIComponent(cb.value)}`;
            document.body.appendChild(iframe);
            setTimeout(() => iframe.remove(), 10000);
        }, i * 1500);
    });
}
</script>
@endpush
