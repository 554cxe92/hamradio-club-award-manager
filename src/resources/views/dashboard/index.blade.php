@extends('layouts.app')
@section('title', __('app.dashboard.title'))

@php
$chartColors = ['#2563eb','#16a34a','#dc2626','#d97706','#7c3aed','#0891b2','#db2777'];
@endphp

@section('content')
<div class="max-w-6xl mx-auto px-4 py-12 space-y-10" x-data="cockpit()">

    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('app.dashboard.title') }}</h1>
            <p class="text-gray-500 text-sm mt-1">
                @if($viewingOther)
                    Viewing dashboard for <span class="font-semibold text-gray-700">{{ $viewedUser->callsign() }}</span>
                @else
                    {{ __('app.dashboard.welcome', ['callsign' => auth()->user()->callsign()]) }}
                @endif
            </p>
        </div>

        {{-- Admin operator switcher --}}
        @if(auth()->user()->isAdmin())
        <form method="GET" action="{{ route('dashboard.index') }}" class="flex items-center gap-2 shrink-0">
            <label class="text-xs font-medium text-gray-500 whitespace-nowrap">View operator:</label>
            <select name="user_id" onchange="this.form.submit()"
                    class="border border-gray-300 rounded px-2.5 py-1.5 text-sm text-gray-700 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                <option value="">— My Dashboard —</option>
                @foreach($allOperators as $op)
                    @if($op->id !== auth()->id())
                    <option value="{{ $op->id }}" @selected($viewingOther && $viewedUser->id === $op->id)>
                        {{ $op->callsign() }}
                    </option>
                    @endif
                @endforeach
            </select>
        </form>
        @endif
    </div>

    {{-- ── My Events (Operator Table) ────────────────────────────────────── --}}
    @if($events->isNotEmpty())
        <div class="space-y-4">
            <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                <svg class="w-5 h-5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                </svg>
                {{ $viewingOther ? $viewedUser->callsign() . "'s Events" : 'My Events' }}
            </h2>
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-[10px] uppercase tracking-wider font-bold text-gray-500">
                            <th class="px-4 py-3">{{ __('app.home.tableCallsign') }}</th>
                            <th class="px-4 py-3 hidden sm:table-cell">{{ __('app.home.tableName') }}</th>
                            <th class="px-4 py-3 text-center">{{ __('app.home.tableStatus') }}</th>
                            <th class="px-4 py-3 text-right">Action</th>
                            <th class="w-10 px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($events as $ev)
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        @if($ev['isOnAir'])
                                            <div class="relative flex h-2.5 w-2.5 flex-shrink-0" title="{{ __('app.event.onAirTooltip') }}">
                                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                                                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-red-500 shadow-[0_0_5px_rgba(239,68,68,0.7)]"></span>
                                            </div>
                                        @elseif($ev['status'] === 'running')
                                            <div class="h-2.5 w-2.5 rounded-full bg-green-500 shadow-[0_0_3px_rgba(34,197,94,0.5)] flex-shrink-0" title="{{ __('app.event.idleTooltip') }}"></div>
                                        @else
                                            <div class="h-2.5 w-2.5 rounded-full bg-gray-300 flex-shrink-0"></div>
                                        @endif
                                        <a href="{{ route('event.show', $ev['slug']) }}" class="font-mono font-bold text-blue-700 hover:underline">
                                            {{ $ev['callsign'] }}
                                        </a>
                                    </div>
                                </td>
                                <td class="px-4 py-3 hidden sm:table-cell text-xs text-gray-500 max-w-[200px] truncate">
                                    {{ $ev['name'] }}
                                </td>
                                <td class="px-4 py-3 text-center">
                                    @if($ev['status'] === 'running')
                                        <span class="px-2 py-0.5 bg-green-100 text-green-700 text-[10px] font-bold uppercase rounded-full">
                                            {{ __('app.event.statusRunning') }}
                                        </span>
                                    @elseif($ev['status'] === 'ended')
                                        <span class="px-2 py-0.5 bg-gray-100 text-gray-600 text-[10px] font-bold uppercase rounded-full">
                                            {{ __('app.event.statusEnded') }}
                                        </span>
                                    @else
                                        <span class="px-2 py-0.5 bg-gray-50 text-gray-400 text-[10px] font-bold uppercase rounded-full">
                                            {{ __('app.event.statusPlanned') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @if(!$viewingOther)
                                        @if($ev['mySession'])
                                            <form method="POST" action="{{ route('dashboard.session.end') }}">
                                                @csrf
                                                <input type="hidden" name="event_id" value="{{ $ev['id'] }}">
                                                <input type="hidden" name="session_id" value="{{ $ev['mySession']->id }}">
                                                <button type="submit"
                                                        class="text-[10px] font-black text-red-600 hover:underline uppercase"
                                                        onclick="return confirm('{{ addslashes(__('app.session.qrtConfirm')) }}')">
                                                    STOP / QRT
                                                </button>
                                            </form>
                                        @elseif($ev['status'] === 'running')
                                            <button @click="openModal(@json($ev))"
                                                    class="text-[10px] font-black text-blue-600 hover:underline uppercase">
                                                {{ __('app.session.goOnAir') }}
                                            </button>
                                        @else
                                            <span class="text-[10px] font-black text-gray-300 uppercase select-none">
                                                Locked
                                            </span>
                                        @endif
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('event.show', $ev['slug']) }}" class="text-gray-400 hover:text-gray-700 transition-colors">
                                        →
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- ── My Performance (admin-style operator stats per event) ─────────── --}}
    @php
        $perfEvents = $events->filter(fn($ev) => $ev['myQsoCount'] > 0)->values();
    @endphp
    @if($perfEvents->isNotEmpty())
    <div class="space-y-4">
        <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
            <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
            </svg>
            {{ $viewingOther ? $viewedUser->callsign() . "'s Performance" : 'My Performance' }}
        </h2>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4">
                {{-- header --}}
                <div class="flex items-center py-1 border-b border-gray-200 text-[10px] uppercase tracking-wide text-gray-400">
                    <span class="w-28">Event</span>
                    <span class="w-14 text-right">QSOs</span>
                    <span class="flex-1 ml-3"></span>
                    <span class="w-24 text-right">On Air</span>
                    <span class="w-20 text-right">QSOs/h</span>
                </div>
                {{-- rows --}}
                @foreach($perfEvents as $ev)
                @php $pct = $ev['eventTotalQsos'] > 0 ? round($ev['myQsoCount'] / $ev['eventTotalQsos'] * 100) : 0; @endphp
                <div class="flex items-center py-2 border-b border-gray-100 last:border-0">
                    <span class="font-bold text-gray-700 w-28 font-mono text-sm truncate">
                        <a href="{{ route('event.show', $ev['slug']) }}" class="hover:text-blue-600 transition-colors">
                            {{ $ev['callsign'] }}
                        </a>
                    </span>
                    <span class="font-bold text-gray-900 w-14 text-right text-sm">{{ number_format($ev['myQsoCount']) }}</span>
                    <div class="flex-1 bg-gray-100 rounded-full h-2 ml-3 min-w-[4rem]" title="{{ $pct }}% of {{ number_format($ev['eventTotalQsos']) }} total QSOs">
                        <div class="bg-purple-600 h-2 rounded-full" style="width: {{ $pct }}%"></div>
                    </div>
                    <span class="text-xs text-gray-500 w-24 text-right">
                        {{ $ev['mySessionHours'] !== null ? number_format($ev['mySessionHours'], 1) . 'h' : '—' }}
                    </span>
                    <span class="text-xs font-semibold w-20 text-right {{ $ev['myQsoRate'] !== null ? 'text-indigo-600' : 'text-gray-400' }}">
                        {{ $ev['myQsoRate'] !== null ? number_format($ev['myQsoRate'], 1) : '—' }}
                    </span>
                </div>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    {{-- ── Two-column layout: Stats (left 40%) + Nav cards (right 60%) ──── --}}
    <div class="flex flex-col lg:flex-row gap-6">

    @if($totalQsos > 0)
    {{-- ── Left column: QSO Statistics (40%) ────────────────────────────── --}}
    <div class="lg:w-2/5 flex-shrink-0">
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm h-full">
        <div class="px-5 py-3 border-b border-gray-100">
            <h2 class="text-base font-semibold text-gray-900">{{ __('app.dashboard.statsTitle') }}</h2>
        </div>
        <div class="px-5 py-4 space-y-4">

            {{-- 4 stat cards (single row) --}}
            <div class="grid grid-cols-4 gap-1.5">
                <div class="border border-gray-200 rounded-md px-2 py-1.5 text-center">
                    <p class="text-[9px] uppercase font-semibold text-gray-400 leading-tight">{{ __('app.dashboard.totalQsos') }}</p>
                    <p class="text-sm font-bold text-gray-900">{{ number_format($totalQsos) }}</p>
                </div>
                <div class="border border-gray-200 rounded-md px-2 py-1.5 text-center">
                    <p class="text-[9px] uppercase font-semibold text-gray-400 leading-tight">{{ __('app.dashboard.statsBands') }}</p>
                    <p class="text-sm font-bold text-gray-900">{{ count($bandData) }}</p>
                </div>
                <div class="border border-gray-200 rounded-md px-2 py-1.5 text-center">
                    <p class="text-[9px] uppercase font-semibold text-gray-400 leading-tight">{{ __('app.dashboard.statsModes') }}</p>
                    <p class="text-sm font-bold text-gray-900">{{ count($modeData) }}</p>
                </div>
                <div class="border border-gray-200 rounded-md px-2 py-1.5 text-center">
                    <p class="text-[9px] uppercase font-semibold text-gray-400 leading-tight">{{ __('app.dashboard.dxccEntities') }}</p>
                    <p class="text-sm font-bold text-gray-900">{{ number_format($uniqueEntities) }}</p>
                </div>
            </div>

            {{-- Tabs --}}
            <div x-data="{ tab: 'mode' }">
                <div class="flex gap-1 mb-3 bg-gray-100 rounded-lg p-1 w-fit">
                    <button
                        @click="tab = 'mode'; $nextTick(() => window._dashModeChart && window._dashModeChart.resize())"
                        :class="tab === 'mode' ? 'bg-white shadow text-gray-900' : 'text-gray-500 hover:text-gray-700'"
                        class="px-3 py-1 rounded-md text-xs font-medium transition">
                        {{ __('app.dashboard.byMode') }}
                    </button>
                    <button
                        @click="tab = 'band'; $nextTick(() => window._dashBandChart && window._dashBandChart.resize())"
                        :class="tab === 'band' ? 'bg-white shadow text-gray-900' : 'text-gray-500 hover:text-gray-700'"
                        class="px-3 py-1 rounded-md text-xs font-medium transition">
                        {{ __('app.dashboard.byBand') }}
                    </button>
                </div>

                {{-- Mode tab --}}
                <div x-show="tab === 'mode'">
                    <div class="relative" style="height:160px">
                        <canvas id="dash-mode-chart"></canvas>
                    </div>
                    <div class="flex flex-wrap gap-1.5 mt-2">
                        @foreach($modeData as $i => $m)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium text-white"
                              style="background-color: {{ $chartColors[$i % count($chartColors)] }}">
                            {{ $m['name'] }}: {{ $m['count'] }}
                        </span>
                        @endforeach
                    </div>
                </div>

                {{-- Band tab --}}
                <div x-show="tab === 'band'" style="display:none">
                    <div class="relative" style="height:160px">
                        <canvas id="dash-band-chart"></canvas>
                    </div>
                    <div class="flex flex-wrap gap-1.5 mt-2">
                        @foreach($bandData as $i => $b)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium text-white"
                              style="background-color: {{ $chartColors[$i % count($chartColors)] }}">
                            {{ $b['name'] }}: {{ $b['count'] }}
                        </span>
                        @endforeach
                    </div>
                </div>
            </div>

        </div>
    </div>
    </div>
    @endif

    {{-- ── Right column: Navigation cards (60%, or full width if no stats) ── --}}
    <div class="{{ $totalQsos > 0 ? 'lg:w-3/5' : 'w-full' }}">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <a href="{{ route('dashboard.upload') }}"
           class="group bg-white border border-gray-200 rounded-xl p-5 shadow-sm hover:border-blue-300 hover:shadow-md transition">
            <div class="flex items-center gap-3 mb-2">
                <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                </svg>
                <h2 class="font-semibold text-gray-900">{{ __('app.dashboard.uploadLog') }}</h2>
            </div>
            <p class="text-sm text-gray-500">{{ __('app.dashboard.uploadLogDesc') }}</p>
        </a>

        <a href="{{ route('dashboard.logbook', $viewingOther ? ['user_id' => $viewedUser->id] : []) }}"
           class="group bg-white border border-gray-200 rounded-xl p-5 shadow-sm hover:border-blue-300 hover:shadow-md transition">
            <div class="flex items-center gap-3 mb-2">
                <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4h13M3 8h9m-9 4h9m5-4v12m0 0l-4-4m4 4l4-4"/>
                </svg>
                <h2 class="font-semibold text-gray-900">{{ __('app.dashboard.logbook') }}</h2>
            </div>
            <p class="text-sm text-gray-500">{{ __('app.dashboard.logbookDesc') }}</p>
        </a>

        <a href="{{ route('dashboard.uploads') }}"
           class="group bg-white border border-gray-200 rounded-xl p-5 shadow-sm hover:border-blue-300 hover:shadow-md transition">
            <div class="flex items-center gap-3 mb-2">
                <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <h2 class="font-semibold text-gray-900">{{ __('app.dashboard.uploadHistory') }}</h2>
            </div>
            <p class="text-sm text-gray-500">{{ __('app.dashboard.uploadHistDesc') }}</p>
        </a>

        <a href="{{ route('home') }}"
           class="group bg-white border border-gray-200 rounded-xl p-5 shadow-sm hover:border-blue-300 hover:shadow-md transition">
            <div class="flex items-center gap-3 mb-2">
                <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/>
                </svg>
                <h2 class="font-semibold text-gray-900">{{ __('app.dashboard.events') }}</h2>
            </div>
            <p class="text-sm text-gray-500">{{ __('app.dashboard.eventsDesc') }}</p>
        </a>
    </div>
    </div>

    </div>{{-- end two-column layout --}}

    {{-- ── Mobile Quick-Action Button (Only on Phones, own dashboard only) ── --}}
    @if(!$viewingOther)
    <div class="sm:hidden fixed bottom-6 right-6 z-40">
        <button @click="openMobileCockpit()"
                class="w-14 h-14 bg-red-600 text-white rounded-full shadow-2xl flex items-center justify-center active:scale-95 transition-transform">
            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
            </svg>
        </button>
    </div>

    {{-- ── Mobile Cockpit Overlay (Full Screen) ───────────────────────────── --}}
    <div x-show="mobileOpen" x-cloak
         class="sm:hidden fixed inset-0 bg-white z-50 flex flex-col overflow-hidden"
         x-transition:enter="transition ease-out duration-300 transform"
         x-transition:enter-start="translate-y-full"
         x-transition:enter-end="translate-y-0"
         x-transition:leave="transition ease-in duration-200 transform"
         x-transition:leave-start="translate-y-0"
         x-transition:leave-end="translate-y-full">
        
        {{-- Mobile Header --}}
        <div class="px-4 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50">
            <h2 class="text-lg font-black uppercase tracking-tight text-gray-900">Mobile Log</h2>
            <button @click="mobileOpen = false" class="p-2 text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto p-4 space-y-6">
            
            {{-- Status Card --}}
            <div class="rounded-2xl p-5 border shadow-sm flex flex-col gap-4"
                 :class="activeSession ? 'bg-green-50 border-green-200' : 'bg-gray-50 border-gray-200'">
                
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-[10px] font-black uppercase text-gray-400">Status</p>
                        <h3 class="text-xl font-bold" :class="activeSession ? 'text-green-800' : 'text-gray-600'">
                            <span x-text="activeSession ? 'ON AIR' : 'OFF AIR'"></span>
                        </h3>
                    </div>
                    <div x-show="activeSession" class="relative flex h-3 w-3">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-3 w-3 bg-red-500"></span>
                    </div>
                </div>

                <template x-if="activeSession">
                    <div class="space-y-3">
                        <div class="grid grid-cols-3 gap-2">
                            <div class="bg-white/60 rounded-lg p-2 text-center">
                                <p class="text-[9px] uppercase font-bold text-gray-400">Event</p>
                                <p class="font-mono font-bold text-xs" x-text="activeSession.event.callsign"></p>
                            </div>
                            <div class="bg-white/60 rounded-lg p-2 text-center">
                                <p class="text-[9px] uppercase font-bold text-gray-400">Band</p>
                                <p class="font-mono font-bold text-xs" x-text="activeSession.band.toUpperCase()"></p>
                            </div>
                            <div class="bg-white/60 rounded-lg p-2 text-center">
                                <p class="text-[9px] uppercase font-bold text-gray-400">Mode</p>
                                <p class="font-mono font-bold text-xs" x-text="activeSession.mode"></p>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('dashboard.session.end') }}">
                            @csrf
                            <input type="hidden" name="event_id" :value="activeSession.event_id">
                            <input type="hidden" name="session_id" :value="activeSession.id">
                            <button type="submit" 
                                    class="w-full py-3 bg-red-600 text-white font-black rounded-xl active:scale-95 transition shadow-lg">
                                QRT
                            </button>
                        </form>
                    </div>
                </template>

                <template x-if="!activeSession">
                    <div class="space-y-4">
                        <p class="text-xs text-gray-500">Select an event below to start operating.</p>
                        <div class="grid grid-cols-1 gap-2">
                            @foreach($events as $ev)
                                @if($ev['status'] === 'running')
                                <button @click="openModal(@json($ev))"
                                        class="flex items-center justify-between p-3 bg-white border border-gray-200 rounded-xl hover:border-blue-500 transition">
                                    <span class="font-mono font-bold text-blue-700">{{ $ev['callsign'] }}</span>
                                    <span class="text-[10px] font-black uppercase text-blue-600">Start →</span>
                                </button>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </template>
            </div>

            {{-- QSO Logging Form (Only if active) --}}
            <template x-if="activeSession">
                <div class="space-y-4">
                    <h3 class="text-sm font-black uppercase tracking-widest text-gray-400">New Contact</h3>
                    <div class="bg-white border border-gray-200 rounded-2xl p-5 shadow-sm space-y-4">
                        <div class="grid grid-cols-1 gap-4">
                            <div>
                                <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1">Callsign</label>
                                <input type="text" x-model="qso.call" @input="qso.call = qso.call.toUpperCase()"
                                       class="w-full text-2xl font-mono font-bold border-gray-200 rounded-xl focus:ring-red-500 focus:border-red-500"
                                       placeholder="HB9..." autofocus>
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1" x-text="rstLabel + ' Sent'"></label>
                                    <input type="text" x-model="qso.rst_sent"
                                           :placeholder="rstPlaceholder"
                                           class="w-full border-gray-200 rounded-xl text-center font-bold">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1" x-text="rstLabel + ' Rcvd'"></label>
                                    <input type="text" x-model="qso.rst_rcvd"
                                           :placeholder="rstPlaceholder"
                                           class="w-full border-gray-200 rounded-xl text-center font-bold">
                                </div>
                            </div>
                        </div>
                        <button @click="saveQso()" 
                                :disabled="qsoSaving || !qso.call"
                                class="w-full py-4 bg-blue-700 text-white font-black rounded-xl shadow-lg active:scale-95 disabled:opacity-50 transition flex items-center justify-center gap-2">
                            <span x-show="!qsoSaving">LOG QSO</span>
                            <span x-show="qsoSaving" class="animate-spin h-4 w-4 border-2 border-white border-t-transparent rounded-full"></span>
                        </button>
                    </div>

                    {{-- Recent Mobile QSOs --}}
                    <div class="space-y-2" x-show="mobileHistory.length > 0">
                        <p class="text-[10px] font-black uppercase text-gray-400">Recent portable QSOs</p>
                        <div class="space-y-1">
                            <template x-for="r in mobileHistory" :key="r.id">
                                <div class="bg-gray-50 px-3 py-2 rounded-lg flex items-center justify-between">
                                    <div>
                                        <span class="font-mono font-bold" x-text="r.call"></span>
                                        <span class="text-[10px] text-gray-400 ml-2" x-text="r.band.toUpperCase() + ' · ' + r.mode"></span>
                                    </div>
                                    <span class="text-[10px] font-mono text-gray-400" x-text="r.time"></span>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </template>

        </div>
    </div>

{{-- ── Go On Air Modal ────────────────────────────────────────────────── --}}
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
                <p class="text-xs text-gray-500 mt-0.5" x-text="selectedEvent ? selectedEvent.callsign : ''"></p>
            </div>
            <button @click="closeModal()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
        </div>

        <form method="POST" action="{{ route('dashboard.session.start') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="event_id" :value="selectedEvent ? selectedEvent.id : ''">

            {{-- Band tiles --}}
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.session.band') }}</label>
                <div class="grid grid-cols-4 gap-1.5">
                    <template x-for="b in availableBands" :key="b">
                        <label class="cursor-pointer">
                            <input type="radio" name="band" :value="b" class="sr-only peer" required
                                   @change="onBandChange(b)">
                            <span class="block text-center px-1 py-1.5 rounded-lg border border-gray-200 text-xs font-mono font-semibold text-gray-600
                                         peer-checked:bg-blue-600 peer-checked:text-white peer-checked:border-blue-600
                                         hover:border-blue-300 transition cursor-pointer"
                                  x-text="b">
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

            <div class="p-3 bg-yellow-50 border border-yellow-200 rounded-lg" x-show="activeSession">
                <p class="text-[10px] text-yellow-800 leading-tight">
                    <strong>Note:</strong> You have an active session for <span x-text="activeSession.event.callsign"></span>.
                    Starting a new one will automatically end your current session (Auto-QRT).
                </p>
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
@endif{{-- !$viewingOther --}}

</div>
@endsection

@push('scripts')
{{-- Chart.js must load before the inline script below --}}
<script src="{{ config('cdn.chartjs.url') }}" integrity="{{ config('cdn.chartjs.integrity') }}" crossorigin="anonymous"></script>
<script>
function cockpit() {
const ALL_BANDS = @json($allBands);
const ALL_MODES = @json($allModes);

// Mode → RST type mapping
const DB_MODES  = ['FT8','FT4','JT65','JT9','JS8','WSPR','MSK144','Q65','FST4'];
const RST_MODES = ['CW','RTTY','PSK31','PSK63','OLIVIA','CONTESTIA','HELL','MFSK','THOR','SSTV','PACKET','AMTOR','PACTOR','AX25','JT6M'];
// Everything else (SSB, USB, LSB, FM, AM, DIGITALVOICE, C4FM, DSTAR, DMR, etc.) → RS

function rstType(mode) {
    if (!mode) return 'rs';
    const m = mode.toUpperCase();
    if (DB_MODES.includes(m))  return 'db';
    if (RST_MODES.includes(m)) return 'rst';
    return 'rs';
}
function rstDefault(mode) {
    const t = rstType(mode);
    if (t === 'db')  return '-10';
    if (t === 'rst') return '599';
    return '59';
}

return {
    show:           @json($errors->any()),
    mobileOpen:     false,
    selectedEvent:  null,
    selectedBand:   null,
    availableBands: [],
    availableModes: [],
    activeSession:  @json($activeSession),

    // Single QSO state for mobile
    qso: { call: '', rst_sent: '', rst_rcvd: '' },
    qsoSaving: false,
    mobileHistory: [],

    // RST helpers exposed to template
    get rstLabel() {
        const t = rstType(this.activeSession?.mode);
        if (t === 'db') return 'SNR';
        return 'RST';
    },
    get rstPlaceholder() {
        return rstDefault(this.activeSession?.mode);
    },

    openMobileCockpit() {
        this.mobileOpen = true;
        this.qso.call = '';
        this.qso.rst_sent = '';
        this.qso.rst_rcvd = '';
    },

    openModal(event) {
        this.selectedEvent = event;
        this.selectedBand  = null;
        const allowedMap   = event.allowedModes || {};
        const keys         = Object.keys(allowedMap);

        this.availableBands = keys.length > 0 ? ALL_BANDS.filter(b => keys.includes(b)) : ALL_BANDS;
        this.show = true;
    },

    closeModal() {
        this.show = false;
    },

    onBandChange(band) {
        this.selectedBand = band;
        const allowedMap  = this.selectedEvent.allowedModes || {};
        const allowed     = allowedMap[band];

        this.availableModes = (allowed && allowed.length > 0)
            ? ALL_MODES.filter(m => allowed.includes(m))
            : ALL_MODES;
    },

    async saveQso() {
        if (!this.qso.call || !this.activeSession) return;
        this.qsoSaving = true;

        try {
            const response = await fetch('{{ route('dashboard.session.qso.store') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    event_id: this.activeSession.event_id,
                    call:     this.qso.call,
                    band:     this.activeSession.band,
                    mode:     this.activeSession.mode,
                    rst_sent: this.qso.rst_sent || rstDefault(this.activeSession?.mode),
                    rst_rcvd: this.qso.rst_rcvd || rstDefault(this.activeSession?.mode),
                })
            });

            const data = await response.json();
            if (response.ok) {
                // Add to local history
                this.mobileHistory.unshift({
                    id:   data.qso.id,
                    call: data.qso.call,
                    band: data.qso.band,
                    mode: data.qso.mode,
                    time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
                });
                // Clear input for next QSO (placeholder shows default)
                this.qso.call = '';
                this.qso.rst_sent = '';
                this.qso.rst_rcvd = '';
                // Limit history to 5
                if (this.mobileHistory.length > 5) this.mobileHistory.pop();
            } else {
                alert(data.message || 'Error saving QSO');
            }
        } catch (e) {
            alert('Network error');
        } finally {
            this.qsoSaving = false;
        }
    }
};
}
// ── Bar charts ...
// ── Bar charts (initialised here, at end of <body>, outside Alpine lifecycle)
// Both canvases are already in the DOM at this point.
;(function () {
    const COLORS = @json($chartColors);
    const modeData = @json($modeData);
    const bandData = @json($bandData);

    const opts = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: { callbacks: { label: ctx => ctx.raw + ' QSOs' } },
        },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
    };

    const modeEl = document.getElementById('dash-mode-chart');
    if (modeEl && modeData.length) {
        window._dashModeChart = new Chart(modeEl, {
            type: 'bar',
            data: {
                labels: modeData.map(m => m.name),
                datasets: [{ data: modeData.map(m => m.count), backgroundColor: modeData.map((_, i) => COLORS[i % COLORS.length]), borderRadius: 4 }],
            },
            options: opts,
        });
    }

    const bandEl = document.getElementById('dash-band-chart');
    if (bandEl && bandData.length) {
        window._dashBandChart = new Chart(bandEl, {
            type: 'bar',
            data: {
                labels: bandData.map(b => b.name),
                datasets: [{ data: bandData.map(b => b.count), backgroundColor: bandData.map((_, i) => COLORS[i % COLORS.length]), borderRadius: 4 }],
            },
            options: opts,
        });
    }
})();

// ── iPad detection (iPadOS 13+ sends desktop UA) ──────────────────────────
// Redirect iPads to cockpit unless user explicitly chose desktop mode
;(function () {
    const params = new URLSearchParams(window.location.search);
    if (params.get('device') === 'desktop') {
        sessionStorage.setItem('cockpit_skip_ipad_detect', '1');
        return;
    }
    if (sessionStorage.getItem('cockpit_skip_ipad_detect')) return;
    const isIPad = navigator.maxTouchPoints > 1
        && /Macintosh/.test(navigator.userAgent)
        && !(/iPhone|Android/).test(navigator.userAgent);
    if (isIPad) {
        window.location.href = '{{ route("dashboard.cockpit") }}?device=tablet';
    }
})();

</script>
@endpush
