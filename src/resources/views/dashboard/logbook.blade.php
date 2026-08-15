@extends('layouts.app')
@section('title', __('app.logbook.title'))

@section('content')
<div class="max-w-5xl mx-auto px-4 py-10 space-y-6" x-data="logbook()">

    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('app.logbook.title') }}</h1>
            <p class="text-sm text-gray-500 mt-1">
                @if($viewingOther && $viewedProfile)
                    Logbook for <span class="font-semibold text-gray-700">{{ $viewedProfile->callsign }}</span>
                @else
                    {{ __('app.logbook.subtitle') }} — <strong>{{ $profileCallsign }}</strong>
                @endif
            </p>
        </div>

        @if(auth()->user()->isAdmin())
        <div class="flex items-center gap-3 shrink-0">
            <form method="GET" action="{{ route('dashboard.logbook') }}" class="flex items-center gap-2">
                <label class="text-xs font-medium text-gray-500 whitespace-nowrap">View operator:</label>
                <select name="user_id" onchange="this.form.submit()"
                        class="border border-gray-300 rounded px-2.5 py-1.5 text-sm text-gray-700 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    <option value="">— My Logbook —</option>
                    @foreach($allProfiles as $p)
                        @if(auth()->user()->profile_id !== $p->id)
                        <option value="{{ $p->id }}" @selected($viewingOther && $viewedProfile && $viewedProfile->id === $p->id)>
                            {{ $p->callsign }}
                        </option>
                        @endif
                    @endforeach
                </select>
            </form>
            <a href="{{ route('dashboard.index') }}"
               class="text-xs text-gray-400 hover:text-gray-600 hover:underline flex items-center gap-1">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
                Dashboard
            </a>
        </div>
        @endif

        @if($authorizedEvents->isNotEmpty())
        <button @click="openAdd()"
                class="px-4 py-2 text-sm bg-indigo-600 text-white rounded hover:bg-indigo-700 font-medium">
            {{ __('app.logbook.addQso') }}
        </button>
        @endif
    </div>

    {{-- ── Filter bar ────────────────────────────────────────────────────────── --}}
    <form x-ref="filterForm" method="GET" action="{{ route('dashboard.logbook') }}" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
        @if(auth()->user()->isAdmin() && request('user_id'))
            <input type="hidden" name="user_id" value="{{ request('user_id') }}">
        @elseif(request('profile_id'))
            <input type="hidden" name="profile_id" value="{{ request('profile_id') }}">
        @endif
        <div class="flex flex-wrap gap-3 items-end">
            {{-- Event (leftmost) --}}
            @if($events->isNotEmpty())
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('app.logbook.event') }}</label>
                <div class="relative">
                    <select name="event_id" @change="$el.closest('form').submit()" class="appearance-none h-8 border border-gray-300 rounded px-2 pr-7 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <option value="">{{ __('app.logbook.filterAllEvents') }}</option>
                        @foreach($events as $ev)
                            <option value="{{ $ev->id }}" @selected(($filters['event_id'] ?? '') == $ev->id)>{{ $ev->callsign }}</option>
                        @endforeach
                    </select>
                    <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2 text-gray-400">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 20 20"><path d="M6 8l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                </div>
            </div>
            @endif
            {{-- Callsign --}}
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('app.logbook.call') }}</label>
                <input type="text" name="call" value="{{ $filters['call'] ?? '' }}"
                       placeholder="HB9…"
                       class="w-28 h-8 border border-gray-300 rounded px-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
            </div>
            {{-- Date from --}}
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('app.logbook.filterFrom') }}</label>
                <input type="datetime-local" name="date_from" value="{{ $filters['date_from'] ?? '' }}"
                       class="h-8 border border-gray-300 rounded px-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
            </div>
            {{-- Date to --}}
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('app.logbook.filterTo') }}</label>
                <input type="datetime-local" name="date_to" value="{{ $filters['date_to'] ?? '' }}"
                       class="h-8 border border-gray-300 rounded px-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
            </div>
            {{-- Band (narrow) --}}
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('app.logbook.band') }}</label>
                <input type="text" name="band" value="{{ $filters['band'] ?? '' }}"
                       placeholder="40m"
                       class="w-16 h-8 border border-gray-300 rounded px-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
            </div>
            {{-- Mode (narrow) --}}
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('app.logbook.mode') }}</label>
                <input type="text" name="mode" value="{{ $filters['mode'] ?? '' }}"
                       placeholder="SSB"
                       class="w-16 h-8 border border-gray-300 rounded px-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
            </div>
            {{-- Country autocomplete --}}
            <div class="relative" @click.outside="filterCountryOpen = false">
                <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('app.logbook.filterCountry') }}</label>
                <div class="relative">
                    <input type="text"
                           x-model="filterCountryQuery"
                           @focus="filterCountrySuggest()"
                           @input="filterCountrySuggest()"
                           @keydown.escape="filterCountryOpen = false"
                           placeholder="Switzerland…"
                           class="w-36 h-8 border border-gray-300 rounded px-2 pr-6 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <button type="button" x-show="filterDxccNumber" @click="filterCountryClear()"
                            class="absolute right-1.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-700 leading-none">&#x2715;</button>
                </div>
                <input type="hidden" name="dxcc" :value="filterDxccNumber">
                <ul x-show="filterCountryOpen && filterCountrySuggestions.length"
                    class="absolute z-50 bg-white border border-gray-200 rounded shadow-md mt-1 max-h-48 overflow-y-auto w-48 text-sm">
                    <template x-for="e in filterCountrySuggestions" :key="e.dxcc">
                        <li @mousedown.prevent="filterCountrySelect(e)"
                            class="px-3 py-2 cursor-pointer hover:bg-indigo-50"
                            x-text="e.name"></li>
                    </template>
                </ul>
            </div>
            {{-- Clear --}}
            <div class="self-end">
                @if(auth()->user()->isAdmin() && request('user_id'))
                <a href="{{ route('dashboard.logbook', ['user_id' => request('user_id')]) }}"
                   class="inline-flex items-center h-8 px-4 text-sm bg-gray-100 text-gray-700 rounded hover:bg-gray-200">{{ __('app.logbook.clearBtn') }}</a>
                @else
                <a href="{{ route('dashboard.logbook', request('profile_id') ? ['profile_id' => request('profile_id')] : []) }}"
                   class="inline-flex items-center h-8 px-4 text-sm bg-gray-100 text-gray-700 rounded hover:bg-gray-200">{{ __('app.logbook.clearBtn') }}</a>
                @endif
            </div>
            {{-- Hidden submit — ensures Enter key always submits the form --}}
            <button type="submit" class="hidden"></button>
        </div>
    </form>

    {{-- ── DXCC enrichment banner ───────────────────────────────────────────── --}}
    <div class="flex items-center gap-3 bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 text-sm"
         x-data="dxccEnrich({{ $missingDxcc }})">
        <button @click="enrich()"
                :disabled="loading"
                class="ml-auto px-3 py-1 text-xs font-medium bg-amber-500 text-white rounded hover:bg-amber-600 disabled:opacity-50 whitespace-nowrap">
            <span x-show="!loading">{{ __('app.logbook.dxccEnrichBtn') }}</span>
            <span x-show="loading">{{ __('app.logbook.dxccEnriching') }}</span>
        </button>
        <span x-show="lastResult" x-text="lastResult" class="text-xs text-amber-700"></span>
    </div>

    @if($qsos->isEmpty())
        <p class="text-sm text-gray-400">{{ __('app.logbook.noQsos') }}</p>
    @else
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="text-left px-4 py-3 font-medium text-gray-600">{{ __('app.logbook.call') }}</th>
                        <th class="text-left px-3 py-3 font-medium text-gray-600 hidden sm:table-cell whitespace-nowrap">{{ __('app.logbook.date') }}</th>
                        <th class="text-left px-3 py-3 font-medium text-gray-600 hidden sm:table-cell whitespace-nowrap">{{ __('app.logbook.time') }} (UTC)</th>
                        <th class="text-left px-3 py-3 font-medium text-gray-600">{{ __('app.logbook.band') }}</th>
                        <th class="text-left px-3 py-3 font-medium text-gray-600">{{ __('app.logbook.mode') }}</th>
                        <th class="text-left px-3 py-3 font-medium text-gray-600 hidden md:table-cell">{{ __('app.logbook.event') }}</th>
                        <th class="text-left px-3 py-3 font-medium text-gray-600 hidden lg:table-cell whitespace-nowrap">{{ __('app.logbook.country') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($qsos as $qso)
                        {{-- ── Regular QSO row ──────────────────────────────────────────── --}}
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5 font-mono font-semibold text-gray-800">{{ $qso->call }}</td>
                            <td class="px-3 py-2.5 hidden sm:table-cell text-gray-600 whitespace-nowrap tabular-nums">{{ $qso->qso_date->format('d.m.Y') }}</td>
                            <td class="px-3 py-2.5 hidden sm:table-cell text-gray-500 whitespace-nowrap tabular-nums font-mono text-xs">{{ $qso->qso_date->format('H:i') }}</td>
                            <td class="px-3 py-2.5 font-mono text-gray-700 text-xs">{{ $qso->band ?? '—' }}</td>
                            <td class="px-3 py-2.5 font-mono text-gray-700 text-xs">{{ $qso->mode ?? '—' }}</td>
                            <td class="px-3 py-2.5 hidden md:table-cell text-gray-500 text-sm">{{ $qso->log?->event?->callsign ?? '—' }}</td>
                            <td class="px-3 py-2.5 hidden lg:table-cell">
                                @if($qso->dxcc)
                                @php
                                    $flag        = \App\Helpers\DxccHelper::flagEmoji($qso->dxcc);
                                    $countryName = $qso->country ?: \App\Helpers\DxccHelper::countryName($qso->dxcc);
                                @endphp
                                <span class="inline-flex items-center gap-1 min-w-0">
                                    @if($flag)<span class="text-base leading-none shrink-0">{{ $flag }}</span>@endif
                                    @if($countryName)<span class="text-sm text-gray-700 truncate max-w-[9rem]">{{ $countryName }}</span>@endif
                                </span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    {{-- Edit pen --}}
                                    <button
                                        data-qso="{{ json_encode(['id' => $qso->id, 'call' => $qso->call, 'qso_date' => $qso->qso_date->format('Y-m-d\TH:i'), 'band' => $qso->band, 'mode' => $qso->mode, 'submode' => $qso->submode, 'freq' => $qso->freq, 'rst_sent' => $qso->rst_sent, 'rst_rcvd' => $qso->rst_rcvd, 'country' => $qso->country, 'dxcc' => $qso->dxcc]) }}"
                                        @click="openEdit(JSON.parse($el.dataset.qso))"
                                        class="text-indigo-500 hover:text-indigo-700 p-1 rounded hover:bg-indigo-50"
                                        title="{{ __('app.logbook.edit') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                        </svg>
                                    </button>
                                    {{-- Add SWL — headphones icon --}}
                                    <button
                                        @click="openSwl({{ $qso->id }})"
                                        class="text-blue-500 hover:text-blue-700 p-1 rounded hover:bg-blue-50"
                                        title="{{ __('app.logbook.swlAdd') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M3 18v-6a9 9 0 0 1 18 0v6"/>
                                            <path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3z"/>
                                            <path d="M3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/>
                                        </svg>
                                    </button>
                                    {{-- Delete trash --}}
                                    <button
                                        @click="deleteQso({{ $qso->id }})"
                                        class="text-red-500 hover:text-red-700 p-1 rounded hover:bg-red-50"
                                        title="{{ __('app.logbook.delete') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <polyline points="3 6 5 6 21 6"/>
                                            <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
                                            <path d="M10 11v6M14 11v6"/>
                                            <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                                        </svg>
                                    </button>
                                </div>
                            </td>
                        </tr>

                        {{-- ── SWL sub-rows ─────────────────────────────────────────────── --}}
                        @foreach($qso->swlEntries as $swl)
                        <tr class="bg-blue-50 border-l-2 border-l-blue-300">
                            <td class="pl-8 pr-4 py-1.5 text-xs" colspan="7">
                                @php
                                    $swlFlag    = $swl->swl_dxcc ? \App\Helpers\DxccHelper::flagEmoji($swl->swl_dxcc) : '';
                                    $swlCountry = $swl->swl_country ?: ($swl->swl_dxcc ? \App\Helpers\DxccHelper::countryName($swl->swl_dxcc) : null);
                                @endphp
                                <span class="inline-flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <span class="bg-blue-100 text-blue-600 font-semibold px-1.5 py-0.5 rounded">SWL</span>
                                    <span class="font-mono font-semibold text-blue-700">{{ $swl->swl_call }}</span>
                                    @if($swl->swl_name)<span class="text-blue-500">— {{ $swl->swl_name }}</span>@endif
                                    @if($swl->swl_qth)<span class="text-blue-400">({{ $swl->swl_qth }})</span>@endif
                                    @if($swl->rst_rcvd)<span class="text-gray-500">RST&nbsp;<span class="font-mono">{{ $swl->rst_rcvd }}</span></span>@endif
                                    <span class="text-gray-400 tabular-nums">{{ $qso->qso_date->format('d.m.Y') }}</span>
                                    <span class="text-gray-400 font-mono tabular-nums">{{ $qso->qso_date->format('H:i') }}</span>
                                    @if($qso->band)<span class="font-mono text-gray-500">{{ $qso->band }}</span>@endif
                                    @if($qso->mode)<span class="font-mono text-gray-500">{{ $qso->mode }}</span>@endif
                                    @if($swl->swl_gridsquare)<span class="font-mono text-gray-400">{{ $swl->swl_gridsquare }}</span>@endif
                                    @if($swlCountry || $swlFlag)
                                        <span class="text-gray-500">
                                            @if($swlFlag)<span class="text-base leading-none">{{ $swlFlag }}</span>@endif
                                            @if($swlCountry)<span class="ml-0.5">{{ $swlCountry }}</span>@endif
                                        </span>
                                    @endif
                                </span>
                            </td>
                            <td class="px-4 py-2 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    {{-- Edit SWL --}}
                                    <button
                                        data-swl="{{ json_encode(['id' => $swl->id, 'swl_call' => $swl->swl_call, 'rst_rcvd' => $swl->rst_rcvd, 'swl_name' => $swl->swl_name, 'swl_qth' => $swl->swl_qth, 'swl_gridsquare' => $swl->swl_gridsquare, 'swl_dxcc' => $swl->swl_dxcc, 'swl_country' => $swl->swl_country]) }}"
                                        @click="openSwlEdit(JSON.parse($el.dataset.swl))"
                                        class="text-indigo-400 hover:text-indigo-600 p-1 rounded hover:bg-indigo-50"
                                        title="{{ __('app.logbook.edit') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                        </svg>
                                    </button>
                                    {{-- Delete SWL --}}
                                    <button
                                        @click="deleteSwl({{ $swl->id }})"
                                        class="text-red-400 hover:text-red-600 p-1 rounded hover:bg-red-50"
                                        title="{{ __('app.logbook.delete') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <polyline points="3 6 5 6 21 6"/>
                                            <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
                                            <path d="M10 11v6M14 11v6"/>
                                            <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                                        </svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @endforeach

                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="text-sm text-gray-400">{{ $qsos->total() }} {{ __('app.logbook.call') }} total</div>
        {{ $qsos->links() }}
    @endif

    <a href="{{ route('dashboard.index') }}" class="text-sm text-gray-400 hover:text-gray-600 hover:underline">{{ __('app.logbook.back') }}</a>

    {{-- ── Add QSO Modal ────────────────────────────────────────────────────── --}}
    <div x-show="addOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40"
         @keydown.escape.window="addOpen = false">

        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg mx-4 p-6 space-y-4"
             @click.stop>

            <h2 class="text-lg font-semibold text-gray-800">{{ __('app.logbook.addTitle') }}</h2>

            <div class="grid grid-cols-2 gap-4">
                @if(auth()->user()->isAdmin())
                {{-- Operator (admin only) --}}
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.operator') }} <span class="text-red-500">*</span></label>
                    <select x-model="newQso.profile_id"
                            class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <option value="">— {{ __('app.logbook.operator') }} —</option>
                        @foreach($allProfiles as $p)
                            <option value="{{ $p->id }}">{{ $p->callsign }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                {{-- Event --}}
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.event') }} <span class="text-red-500">*</span></label>
                    <select x-model="newQso.event_id"
                            class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <option value="">— {{ __('app.logbook.event') }} —</option>
                        @foreach($authorizedEvents as $ev)
                            <option value="{{ $ev->id }}">{{ $ev->callsign }}@if($ev->name) — {{ $ev->name }}@endif</option>
                        @endforeach
                    </select>
                </div>
                {{-- Callsign --}}
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.call') }} <span class="text-red-500">*</span></label>
                    <input x-model="newQso.call" type="text"
                           @input="newQso.call = $event.target.value.toUpperCase()"
                           maxlength="20"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                {{-- Date + Time UTC --}}
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.date') }} / {{ __('app.logbook.time') }} UTC <span class="text-red-500">*</span></label>
                    <input type="text"
                           x-init="() => { let fp = makeFlatpickr($el); $watch('addOpen', v => { if (v) { fp.clear(); newQso.qso_date = ''; } }); }"
                           @change="newQso.qso_date = $event.target.value"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                {{-- Band --}}
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.band') }}</label>
                    <select x-model="newQso.band"
                            class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <option value="">—</option>
                        @foreach($bands as $b)
                            <option value="{{ $b }}">{{ $b }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- Mode --}}
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.mode') }}</label>
                    <select x-model="newQso.mode"
                            class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <option value="">—</option>
                        @foreach($modes as $m)
                            <option value="{{ $m }}">{{ $m }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- RST Sent --}}
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.rstSent') }}</label>
                    <input x-model="newQso.rst_sent" type="text" maxlength="10" placeholder="59"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                {{-- RST Rcvd --}}
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.rstRcvd') }}</label>
                    <input x-model="newQso.rst_rcvd" type="text" maxlength="10" placeholder="59"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
            </div>

            <p x-show="addError" x-text="addError" class="text-sm text-red-600"></p>

            <div class="flex justify-end gap-3 pt-2 border-t border-gray-100">
                <button @click="addOpen = false"
                        class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">{{ __('app.logbook.cancel') }}</button>
                <button @click="saveAdd()" :disabled="addSaving"
                        class="px-4 py-2 text-sm bg-indigo-600 text-white rounded hover:bg-indigo-700 disabled:opacity-50">
                    <span x-show="!addSaving">{{ __('app.logbook.save') }}</span>
                    <span x-show="addSaving">{{ __('app.logbook.adding') }}</span>
                </button>
            </div>
        </div>
    </div>

    {{-- ── Edit QSO Modal ────────────────────────────────────────────────────── --}}
    <div x-show="editOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40"
         @keydown.escape.window="editOpen = false">

        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg mx-4 p-6 space-y-4"
             @click.stop>

            <h2 class="text-lg font-semibold text-gray-800">{{ __('app.logbook.editTitle') }}</h2>

            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.call') }}</label>
                    <input x-model="qso.call" type="text"
                           @input="qso.call = $event.target.value.toUpperCase()"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.date') }} (UTC)</label>
                    <input type="text"
                           x-init="() => { let fp = makeFlatpickr($el); $watch('qso.qso_date', v => { if (v) fp.setDate(v, false); }); }"
                           @change="qso.qso_date = $event.target.value"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.band') }}</label>
                    <input x-model="qso.band" type="text"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.mode') }}</label>
                    <input x-model="qso.mode" type="text"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.submode') }}</label>
                    <input x-model="qso.submode" type="text"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.freq') }} (MHz)</label>
                    <input x-model="qso.freq" type="number" step="0.001"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.rstSent') }}</label>
                    <input x-model="qso.rst_sent" type="text"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.rstRcvd') }}</label>
                    <input x-model="qso.rst_rcvd" type="text"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                {{-- Country (left) + DXCC number (right) --}}
                <div class="relative">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.country') }}</label>
                    <input x-model="qso.country" type="text" autocomplete="off"
                           @input.debounce.200ms="filterCountries($event.target.value, 'qso')"
                           @blur.debounce.150ms="qsoCountryOpen = false"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <ul x-show="qsoCountryOpen" class="absolute z-30 left-0 right-0 bg-white border border-gray-200 rounded shadow-lg max-h-48 overflow-y-auto text-sm">
                        <template x-for="s in qsoCountrySuggestions" :key="s.dxcc">
                            <li @mousedown.prevent="qso.country = s.name; qso.dxcc = s.dxcc; qsoCountryOpen = false"
                                class="px-3 py-1.5 hover:bg-indigo-50 cursor-pointer flex justify-between">
                                <span x-text="s.name"></span>
                                <span class="text-gray-400 font-mono text-xs" x-text="s.dxcc"></span>
                            </li>
                        </template>
                    </ul>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">DXCC #</label>
                    <input x-model="qso.dxcc" type="number" min="0" max="65535"
                           @input="lookupDxccNumber($event.target.value, qso, 'country')"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.comment') }}</label>
                    <textarea x-model="qso.comment" rows="2"
                              class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400"
                              placeholder="{{ __('app.logbook.commentPlaceholder') }}"></textarea>
                    <p class="mt-1 text-xs text-gray-400">{{ __('app.logbook.commentDesc') }}</p>
                </div>
            </div>

            <p x-show="errorMsg" x-text="errorMsg" class="text-sm text-red-600"></p>

            <div class="flex justify-end gap-3 pt-2 border-t border-gray-100">
                <button @click="editOpen = false"
                        class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">{{ __('app.logbook.cancel') }}</button>
                <button @click="saveEdit()" :disabled="saving"
                        class="px-4 py-2 text-sm bg-indigo-600 text-white rounded hover:bg-indigo-700 disabled:opacity-50">
                    <span x-show="!saving">{{ __('app.logbook.save') }}</span>
                    <span x-show="saving">{{ __('app.logbook.saving') }}</span>
                </button>
            </div>
        </div>
    </div>

    {{-- ── Add SWL Modal ─────────────────────────────────────────────────────── --}}
    <div x-show="swlOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40"
         @keydown.escape.window="swlOpen = false">

        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg mx-4 p-6 space-y-4"
             @click.stop>

            <h2 class="text-lg font-semibold text-gray-800">{{ __('app.logbook.swlTitle') }}</h2>

            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlCall') }} <span class="text-red-500">*</span></label>
                    <input x-model="swl.swl_call" type="text"
                           @input="swl.swl_call = $event.target.value.toUpperCase(); swlError = ''"
                           placeholder="{{ __('app.logbook.swlPlaceholder') }}"
                           maxlength="30"
                           :class="swlError ? 'border-red-400 focus:ring-red-300' : 'border-gray-300 focus:ring-blue-400'"
                           class="w-full border rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2">
                    <p x-show="swlError" x-text="swlError" class="text-xs text-red-500 mt-1"></p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlRstRcvd') }}</label>
                    <input x-model="swl.rst_rcvd" type="text" maxlength="10"
                           placeholder="59"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlGridsquare') }}</label>
                    <input x-model="swl.swl_gridsquare" type="text" maxlength="10"
                           placeholder="JN47"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlName') }}</label>
                    <input x-model="swl.swl_name" type="text" maxlength="120"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlQth') }}</label>
                    <input x-model="swl.swl_qth" type="text" maxlength="120"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>
                {{-- Country (left) + DXCC number (right) --}}
                <div class="relative">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlCountry') }}</label>
                    <input x-model="swl.swl_country" type="text" maxlength="60" autocomplete="off"
                           @input.debounce.200ms="filterCountries($event.target.value, 'swl')"
                           @blur.debounce.150ms="swlCountryOpen = false"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                    <ul x-show="swlCountryOpen" class="absolute z-30 left-0 right-0 bg-white border border-gray-200 rounded shadow-lg max-h-48 overflow-y-auto text-sm">
                        <template x-for="s in swlCountrySuggestions" :key="s.dxcc">
                            <li @mousedown.prevent="swl.swl_country = s.name; swl.swl_dxcc = s.dxcc; swlCountryOpen = false"
                                class="px-3 py-1.5 hover:bg-blue-50 cursor-pointer flex justify-between">
                                <span x-text="s.name"></span>
                                <span class="text-gray-400 font-mono text-xs" x-text="s.dxcc"></span>
                            </li>
                        </template>
                    </ul>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">DXCC #</label>
                    <input x-model="swl.swl_dxcc" type="number" min="0" max="65535"
                           @input="lookupDxccNumber($event.target.value, swl, 'swl_country')"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>
            </div>

            <div class="flex justify-end gap-3 pt-2 border-t border-gray-100">
                <button @click="swlOpen = false"
                        class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">{{ __('app.logbook.cancel') }}</button>
                <button @click="addSwl()" :disabled="swlSaving"
                        class="px-4 py-2 text-sm bg-blue-600 text-white rounded hover:bg-blue-700 disabled:opacity-50">
                    <span x-show="!swlSaving">{{ __('app.logbook.swlAdd') }}</span>
                    <span x-show="swlSaving">{{ __('app.logbook.saving') }}</span>
                </button>
            </div>
        </div>
    </div>

    {{-- ── Edit SWL Modal ────────────────────────────────────────────────────── --}}
    <div x-show="swlEditOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40"
         @keydown.escape.window="swlEditOpen = false">

        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg mx-4 p-6 space-y-4"
             @click.stop>

            <h2 class="text-lg font-semibold text-gray-800">{{ __('app.logbook.swlEditTitle') }}</h2>

            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlCall') }} <span class="text-red-500">*</span></label>
                    <input x-model="swlEdit.swl_call" type="text"
                           @input="swlEdit.swl_call = $event.target.value.toUpperCase()"
                           maxlength="30"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlRstRcvd') }}</label>
                    <input x-model="swlEdit.rst_rcvd" type="text" maxlength="10"
                           placeholder="59"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlGridsquare') }}</label>
                    <input x-model="swlEdit.swl_gridsquare" type="text" maxlength="10"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlName') }}</label>
                    <input x-model="swlEdit.swl_name" type="text" maxlength="120"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlQth') }}</label>
                    <input x-model="swlEdit.swl_qth" type="text" maxlength="120"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>
                {{-- Country (left) + DXCC number (right) --}}
                <div class="relative">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlCountry') }}</label>
                    <input x-model="swlEdit.swl_country" type="text" maxlength="60" autocomplete="off"
                           @input.debounce.200ms="filterCountries($event.target.value, 'swlEdit')"
                           @blur.debounce.150ms="swlEditCountryOpen = false"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                    <ul x-show="swlEditCountryOpen" class="absolute z-30 left-0 right-0 bg-white border border-gray-200 rounded shadow-lg max-h-48 overflow-y-auto text-sm">
                        <template x-for="s in swlEditCountrySuggestions" :key="s.dxcc">
                            <li @mousedown.prevent="swlEdit.swl_country = s.name; swlEdit.swl_dxcc = s.dxcc; swlEditCountryOpen = false"
                                class="px-3 py-1.5 hover:bg-blue-50 cursor-pointer flex justify-between">
                                <span x-text="s.name"></span>
                                <span class="text-gray-400 font-mono text-xs" x-text="s.dxcc"></span>
                            </li>
                        </template>
                    </ul>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">DXCC #</label>
                    <input x-model="swlEdit.swl_dxcc" type="number" min="0" max="65535"
                           @input="lookupDxccNumber($event.target.value, swlEdit, 'swl_country')"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>
            </div>

            <p x-show="swlEditError" x-text="swlEditError" class="text-sm text-red-600"></p>

            <div class="flex justify-end gap-3 pt-2 border-t border-gray-100">
                <button @click="swlEditOpen = false"
                        class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">{{ __('app.logbook.cancel') }}</button>
                <button @click="saveSwlEdit()" :disabled="swlEditSaving"
                        class="px-4 py-2 text-sm bg-blue-600 text-white rounded hover:bg-blue-700 disabled:opacity-50">
                    <span x-show="!swlEditSaving">{{ __('app.logbook.save') }}</span>
                    <span x-show="swlEditSaving">{{ __('app.logbook.saving') }}</span>
                </button>
            </div>
        </div>
    </div>

</div>

@push('scripts')
<script>
const DXCC_DATA = @json($dxccList);

function dxccEnrich(initial) {
    return {
        missing:    initial,
        loading:    false,
        lastResult: '',

        async enrich() {
            this.loading    = true;
            this.lastResult = '';
            try {
                const params = new URLSearchParams(window.location.search);
                const profileId = params.get('profile_id') ?? '';
                const url = '/dashboard/enrich-dxcc' + (profileId ? '?profile_id=' + profileId : '');

                const resp = await fetch(url, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                });
                const data = await resp.json();
                if (resp.ok) {
                    this.missing    = data.remaining;
                    this.lastResult = data.enriched + ' {{ __('app.logbook.dxccEnrichedSuffix') }}' +
                                      (data.remaining > 0 ? ', ' + data.remaining + ' {{ __('app.logbook.dxccRemaining') }}' : '');
                    if (data.remaining === 0) {
                        setTimeout(() => window.location.reload(), 800);
                    }
                }
            } catch { /* silent */ } finally {
                this.loading = false;
            }
        },
    };
}

function logbook() {
    return {
        // Add QSO modal
        addOpen:   false,
        addSaving: false,
        addError:  '',
        newQso:    { profile_id: '', event_id: '', call: '', qso_date: '', band: '', mode: '', rst_sent: '59', rst_rcvd: '59' },

        // Edit QSO modal
        editOpen:  false,
        saving:    false,
        errorMsg:  '',
        qso:       {},

        // Add SWL modal
        swlOpen:   false,
        swlQsoId:  null,
        swlSaving: false,
        swlError:  '',
        swl:       { swl_call: '', rst_rcvd: '', swl_name: '', swl_qth: '', swl_gridsquare: '', swl_dxcc: '', swl_country: '' },

        // Edit SWL modal
        swlEditOpen:   false,
        swlEditSaving: false,
        swlEditError:  '',
        swlEdit:       {},

        // Filter bar country autocomplete
        filterCountryQuery:       '{{ addslashes($filterCountryName) }}',
        filterDxccNumber:         '{{ $filters['dxcc'] ?? '' }}',
        filterCountrySuggestions: [],
        filterCountryOpen:        false,

        // Country autocomplete state (QSO / SWL modals)
        qsoCountrySuggestions:     [],  qsoCountryOpen:     false,
        swlCountrySuggestions:     [],  swlCountryOpen:     false,
        swlEditCountrySuggestions: [],  swlEditCountryOpen: false,

        // ── Filter bar country autocomplete ──────────────────────────────────

        filterCountrySuggest() {
            const q = this.filterCountryQuery.toLowerCase().trim();
            if (!q) {
                this.filterDxccNumber = '';
                this.filterCountrySuggestions = DXCC_DATA.slice(0, 20);
                this.filterCountryOpen = true;
                return;
            }
            this.filterDxccNumber = '';
            this.filterCountrySuggestions = DXCC_DATA.filter(d => d.name.toLowerCase().includes(q)).slice(0, 20);
            this.filterCountryOpen = this.filterCountrySuggestions.length > 0;
        },

        filterCountrySelect(entity) {
            this.filterCountryQuery = entity.name;
            this.filterDxccNumber   = entity.dxcc;
            this.filterCountryOpen  = false;
            this.$nextTick(() => this.$refs.filterForm.submit());
        },

        filterCountryClear() {
            this.filterCountryQuery = '';
            this.filterDxccNumber   = '';
            this.filterCountryOpen  = false;
            this.$nextTick(() => this.$refs.filterForm.submit());
        },

        // ── DXCC autocomplete helpers ─────────────────────────────────────────

        // Filter DXCC_DATA by country name; populate suggestions for the given target prefix.
        filterCountries(value, target) {
            if (value.length < 2) {
                this[target + 'CountrySuggestions'] = [];
                this[target + 'CountryOpen']        = false;
                return;
            }
            const q = value.toLowerCase();
            this[target + 'CountrySuggestions'] = DXCC_DATA
                .filter(d => d.name.toLowerCase().includes(q))
                .slice(0, 8);
            this[target + 'CountryOpen'] = this[target + 'CountrySuggestions'].length > 0;
        },

        // When DXCC number is typed, fill the country field on the given model object.
        lookupDxccNumber(value, modelObj, countryField) {
            const num   = parseInt(value, 10);
            const match = isNaN(num) ? null : DXCC_DATA.find(d => d.dxcc === num);
            if (match) modelObj[countryField] = match.name;
        },

        // ─────────────────────────────────────────────────────────────────────

        openAdd() {
            const params = new URLSearchParams(window.location.search);
            this.newQso   = { profile_id: params.get('profile_id') ?? '', event_id: '', call: '', qso_date: '', band: '', mode: '', rst_sent: '59', rst_rcvd: '59' };
            this.addError = '';
            this.addOpen  = true;
        },

        async saveAdd() {
            if (! this.newQso.event_id || ! this.newQso.call.trim() || ! this.newQso.qso_date) {
                this.addError = '{{ __('app.logbook.addRequiredError') }}';
                return;
            }
            this.addSaving = true;
            this.addError  = '';
            try {
                const resp = await fetch('/dashboard/qso', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify(this.newQso),
                });
                const data = await resp.json();
                if (resp.ok) {
                    this.addOpen = false;
                    window.location.reload();
                } else {
                    this.addError = data.message ?? '{{ __('app.logbook.saveError') }}';
                }
            } catch {
                this.addError = '{{ __('app.logbook.saveError') }}';
            } finally {
                this.addSaving = false;
            }
        },

        openEdit(data) {
            this.qso      = { ...data };
            this.errorMsg = '';
            this.editOpen = true;
        },

        openSwl(qsoId) {
            this.swlQsoId = qsoId;
            this.swl      = { swl_call: '', rst_rcvd: '', swl_name: '', swl_qth: '', swl_gridsquare: '', swl_dxcc: '', swl_country: '' };
            this.swlError = '';
            this.swlOpen  = true;
        },

        openSwlEdit(data) {
            this.swlEdit      = { ...data };
            this.swlEditError = '';
            this.swlEditOpen  = true;
        },

        async addSwl() {
            if (! this.swl.swl_call.trim()) return;
            this.swlSaving = true;
            this.swlError  = '';
            try {
                const resp = await fetch(`/dashboard/qso/${this.swlQsoId}/swl`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify(this.swl),
                });
                const data = await resp.json();
                if (resp.ok) {
                    this.swlOpen = false;
                    window.location.reload();
                } else {
                    this.swlError = data.message ?? '{{ __('app.logbook.saveError') }}';
                }
            } catch {
                this.swlError = '{{ __('app.logbook.saveError') }}';
            } finally {
                this.swlSaving = false;
            }
        },

        async saveSwlEdit() {
            this.swlEditSaving = true;
            this.swlEditError  = '';
            try {
                const resp = await fetch(`/dashboard/swl/${this.swlEdit.id}`, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify(this.swlEdit),
                });
                if (resp.ok) {
                    this.swlEditOpen = false;
                    window.location.reload();
                } else {
                    const data = await resp.json();
                    this.swlEditError = data.message ?? '{{ __('app.logbook.saveError') }}';
                }
            } catch {
                this.swlEditError = '{{ __('app.logbook.saveError') }}';
            } finally {
                this.swlEditSaving = false;
            }
        },

        async deleteSwl(swlId) {
            if (! confirm('{{ __('app.logbook.swlDeleteConfirm') }}')) return;
            try {
                const resp = await fetch(`/dashboard/swl/${swlId}`, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                });
                if (resp.ok) window.location.reload();
            } catch { /* silent */ }
        },

        async deleteQso(qsoId) {
            if (! confirm('{{ __('app.logbook.deleteConfirm') }}')) return;
            try {
                const resp = await fetch(`/dashboard/qso/${qsoId}`, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                });
                if (resp.ok) window.location.reload();
            } catch { /* silent */ }
        },

        async saveEdit() {
            this.saving   = true;
            this.errorMsg = '';
            try {
                const resp = await fetch(`/dashboard/qso/${this.qso.id}/notes`, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ comment: this.qso.comment }),
                });
                if (resp.ok) {
                    const data = await resp.json();
                    this.qso.comment = data.comment;
                    this.editOpen = false;
                    window.location.reload();
                } else {
                    const data = await resp.json();
                    this.errorMsg = data.message ?? '{{ __('app.logbook.saveError') }}';
                }
            } catch {
                this.errorMsg = '{{ __('app.logbook.saveError') }}';
            } finally {
                this.saving = false;
            }
        },
    };
}
</script>
@endpush
@endsection
