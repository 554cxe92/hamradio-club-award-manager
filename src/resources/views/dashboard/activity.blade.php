@extends('layouts.app')
@section('title', __('app.header.activity'))

@section('content')
<div class="max-w-7xl mx-auto px-4 py-8" x-data="activityPanel()" x-init="init()">

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900">{{ __('app.header.activity') }}</h1>
        <p class="text-sm text-gray-500 mt-1">{{ __('app.admin.loggedInAs') }} <strong>{{ auth()->user()->callsign() }}</strong></p>
    </div>

    {{-- Tab bar --}}
    <div class="border-b border-gray-200 mb-6">
        <nav class="-mb-px flex space-x-6 overflow-x-auto">
            <button @click="activeTab = 'stats'"
                    :class="activeTab === 'stats' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                    class="whitespace-nowrap py-3 px-1 border-b-2 font-medium text-sm transition-colors">
                {{ __('app.admin.tabStats') }}
            </button>
            <button @click="activeTab = 'sessions'"
                    :class="activeTab === 'sessions' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                    class="whitespace-nowrap py-3 px-1 border-b-2 font-medium text-sm transition-colors">
                {{ __('app.admin.tabSessions') }}
            </button>
            <button @click="activeTab = 'logbook'"
                    :class="activeTab === 'logbook' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                    class="whitespace-nowrap py-3 px-1 border-b-2 font-medium text-sm transition-colors">
                {{ __('app.admin.tabLogbook') }}
            </button>
        </nav>
    </div>

    {{-- ── Stats tab ────────────────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'stats'" x-cloak>
        <div class="space-y-6">
            <div class="flex items-center gap-3 flex-wrap">
                <h2 class="text-lg font-semibold text-gray-800">{{ __('app.admin.bandModeStats') }}</h2>
                <div class="flex items-center gap-2">
                    <label class="text-sm font-medium text-gray-700">{{ __('app.admin.event') }}</label>
                    <select x-model="statsEventId" @change="loadStats()" class="border border-gray-300 rounded px-3 py-1.5 text-sm">
                        <option value="">{{ __('app.admin.allEvents') }}</option>
                        @foreach ($events as $event)
                        <option value="{{ $event->id }}">{{ $event->callsign }} ({{ $event->slug ?? $event->id }})</option>
                        @endforeach
                    </select>
                </div>
                <p class="text-sm text-gray-500">{{ __('app.admin.totalQsos') }}: <strong x-text="statsTotalQsos"></strong></p>
            </div>

            <template x-if="statsError">
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded text-sm" x-text="statsError"></div>
            </template>

            <div class="grid grid-cols-2 gap-6">
                {{-- Band distribution --}}
                <div class="bg-white border border-gray-200 rounded-lg p-6">
                    <h3 class="text-sm font-semibold text-gray-700 mb-4">{{ __('app.admin.bandDistribution') }}</h3>
                    <div class="space-y-2">
                        <template x-if="statsLoading">
                            <div class="text-center text-gray-400 py-8">Loading...</div>
                        </template>
                        <template x-if="!statsLoading && stats.bands.length === 0">
                            <div class="text-center text-gray-400 py-8">No QSOs yet</div>
                        </template>
                        <template x-for="entry in stats.bands" :key="entry.label">
                            <div class="flex items-center justify-between py-2 border-b border-gray-100">
                                <span class="font-mono text-sm text-gray-700" x-text="entry.label"></span>
                                <div class="flex items-center gap-3">
                                    <span class="font-bold text-gray-900" x-text="entry.count"></span>
                                    <div class="w-32 bg-gray-100 rounded-full h-2">
                                        <div class="bg-blue-600 h-2 rounded-full" :style="`width: ${(entry.count / statsTotalQsos * 100)}%`"></div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Mode distribution --}}
                <div class="bg-white border border-gray-200 rounded-lg p-6">
                    <h3 class="text-sm font-semibold text-gray-700 mb-4">{{ __('app.admin.modeDistribution') }}</h3>
                    <div class="space-y-2">
                        <template x-if="statsLoading">
                            <div class="text-center text-gray-400 py-8">Loading...</div>
                        </template>
                        <template x-if="!statsLoading && stats.modes.length === 0">
                            <div class="text-center text-gray-400 py-8">No QSOs yet</div>
                        </template>
                        <template x-for="entry in stats.modes" :key="entry.label">
                            <div class="flex items-center justify-between py-2 border-b border-gray-100">
                                <span class="font-bold text-gray-700" x-text="entry.label"></span>
                                <div class="flex items-center gap-3">
                                    <span class="font-bold text-gray-900" x-text="entry.count"></span>
                                    <div class="w-32 bg-gray-100 rounded-full h-2">
                                        <div class="bg-green-600 h-2 rounded-full" :style="`width: ${(entry.count / statsTotalQsos * 100)}%`"></div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Operator performance --}}
                <div class="bg-white border border-gray-200 rounded-lg p-6">
                    <h3 class="text-sm font-semibold text-gray-700 mb-4">{{ __('app.admin.operatorStats') }}</h3>
                    <div>
                        <template x-if="statsLoading">
                            <div class="text-center text-gray-400 py-8">Loading...</div>
                        </template>
                        <template x-if="!statsLoading && statsOperators.length === 0">
                            <div class="text-center text-gray-400 py-8">No data available</div>
                        </template>
                        <template x-if="!statsLoading && statsOperators.length > 0">
                            <div>
                                <div class="flex items-center py-1 border-b border-gray-200 text-[10px] uppercase tracking-wide text-gray-400">
                                    <span class="w-24">{{ __('app.admin.callsign') }}</span>
                                    <span class="w-12 text-right">QSOs</span>
                                    <span class="w-32 ml-3"></span>
                                    <span class="w-16 text-right">{{ __('app.admin.onAirHours') }}</span>
                                    <span class="w-20 text-right">{{ __('app.admin.qsoPerHour') }}</span>
                                </div>
                                <template x-for="op in statsOperators" :key="op.callsign">
                                    <div class="flex items-center py-2 border-b border-gray-100">
                                        <span class="font-bold text-gray-700 w-24" x-text="op.callsign"></span>
                                        <span class="font-bold text-gray-900 w-12 text-right" x-text="op.count"></span>
                                        <div class="w-32 bg-gray-100 rounded-full h-2 ml-3">
                                            <div class="bg-purple-600 h-2 rounded-full" :style="`width: ${(op.count / statsTotalQsos * 100)}%`"></div>
                                        </div>
                                        <span class="text-xs text-gray-500 w-16 text-right" x-text="op.session_hours > 0 ? op.session_hours + 'h' : '—'"></span>
                                        <span class="text-xs font-semibold w-20 text-right"
                                              :class="op.qso_per_hour ? 'text-indigo-600' : 'text-gray-400'"
                                              x-text="op.qso_per_hour ? op.qso_per_hour : '—'"></span>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Hourly distribution (UTC) --}}
                <div class="bg-white border border-gray-200 rounded-lg p-6">
                    <h3 class="text-sm font-semibold text-gray-700 mb-4">{{ __('app.admin.hourlyDistribution') }}</h3>
                    <template x-if="statsLoading">
                        <div class="text-center text-gray-400 py-8">Loading...</div>
                    </template>
                    <template x-if="!statsLoading && statsActivity.length === 0">
                        <div class="text-center text-gray-400 py-8">No activity yet</div>
                    </template>
                    <template x-if="!statsLoading && statsActivity.length > 0">
                        <div>
                            <div class="flex items-end gap-px" style="height: 140px;">
                                <template x-for="slot in statsActivity" :key="slot.hour">
                                    <div class="flex-1 flex flex-col items-center justify-end h-full group relative">
                                        <div class="absolute -top-5 left-1/2 -translate-x-1/2 bg-gray-800 text-white text-xs px-1.5 py-0.5 rounded opacity-0 group-hover:opacity-100 transition-opacity whitespace-nowrap pointer-events-none"
                                             x-text="slot.hour + ' UTC — ' + slot.count + ' QSOs'"></div>
                                        <div class="w-full bg-orange-500 rounded-t transition-all hover:bg-orange-600"
                                             :style="`height: ${(slot.count / Math.max(...statsActivity.map(s => s.count), 1) * 100)}%`"></div>
                                    </div>
                                </template>
                            </div>
                            <div class="flex gap-px mt-1">
                                <template x-for="slot in statsActivity" :key="'lbl-'+slot.hour">
                                    <div class="flex-1 text-center">
                                        <span class="text-[9px] font-mono text-gray-400" x-text="slot.hour.replace(':00','')"></span>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="flex items-center justify-between">
                <p class="text-sm text-gray-500">{{ __('app.admin.totalQsos') }}: <strong x-text="statsTotalQsos"></strong></p>
                <button @click="loadStats()" :disabled="statsLoading"
                        class="px-4 py-2 border border-gray-300 rounded text-sm font-medium hover:bg-gray-50 disabled:opacity-50">
                    <span x-show="!statsLoading">{{ __('app.admin.refresh') }}</span>
                    <span x-show="statsLoading" class="animate-spin inline-block w-4 h-4 border-2 border-gray-500 border-t-transparent rounded-full"></span>
                </button>
            </div>
        </div>
    </div>

    {{-- ── Sessions tab ────────────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'sessions'" x-cloak>
        <div class="space-y-6">

            {{-- Event filter --}}
            <div class="bg-white border border-gray-200 rounded-lg p-5">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-lg font-semibold text-gray-800">{{ __('app.session.auditTitle') }}</h2>
                    <button @click="sessionsLoad()"
                            class="bg-indigo-600 text-white px-3 py-1.5 rounded text-xs font-medium hover:bg-indigo-700 transition">
                        {{ __('app.admin.refresh') }}
                    </button>
                </div>
                <div class="flex items-center gap-3 flex-wrap">
                    <div class="relative min-w-[320px]" x-data="{ sessDropOpen: false }">
                        <button @click="sessDropOpen = !sessDropOpen" @click.outside="sessDropOpen = false"
                                class="w-full flex items-center justify-between border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white hover:border-indigo-400 transition">
                            <span class="truncate" x-text="sessionsEventIds.length === 0
                                ? '{{ __('app.admin.selectEvent') }}'
                                : sessionsEventIds.length + ' event' + (sessionsEventIds.length > 1 ? 's' : '') + ' selected'">
                            </span>
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0 ml-2 transition-transform" :class="sessDropOpen && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </button>
                        <div x-show="sessDropOpen" x-cloak x-transition
                             class="absolute z-50 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-60 overflow-y-auto">
                            <div class="sticky top-0 bg-gray-50 border-b border-gray-200 px-3 py-2 flex gap-3">
                                <button @click="sessionsSelectAll()" class="text-xs text-indigo-600 hover:underline font-medium">{{ __('app.session.all') }}</button>
                                <button @click="sessionsSelectNone()" class="text-xs text-gray-400 hover:underline font-medium">{{ __('app.session.none') }}</button>
                            </div>
                            <template x-for="ev in _sessionsEventOptions" :key="ev.id">
                                <label class="flex items-center gap-2.5 px-3 py-2 hover:bg-gray-50 cursor-pointer text-sm">
                                    <input type="checkbox"
                                           :value="ev.id"
                                           :checked="sessionsEventIds.includes(ev.id)"
                                           @change="sessionsToggleEvent(ev.id)"
                                           class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    <span class="font-mono font-semibold" x-text="ev.callsign"></span>
                                    <span class="text-gray-400 truncate text-xs" x-text="ev.name || ''"></span>
                                    <span class="ml-auto text-[10px] font-medium px-1.5 py-0.5 rounded-full flex-shrink-0"
                                          :class="ev.status === 'running' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'"
                                          x-text="ev.status === 'running' ? '{{ __('app.session.statusRunning') }}' : '{{ __('app.session.statusEnded') }}'"></span>
                                </label>
                            </template>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="id in sessionsEventIds" :key="id">
                            <span class="inline-flex items-center gap-1 bg-indigo-50 border border-indigo-200 text-indigo-700 text-xs font-mono font-semibold px-2 py-0.5 rounded-full">
                                <span x-text="_sessionsEventOptions.find(e => e.id === id)?.callsign || id"></span>
                                <button @click="sessionsToggleEvent(id)" class="text-indigo-400 hover:text-indigo-700 ml-0.5">&times;</button>
                            </span>
                        </template>
                    </div>
                </div>
            </div>

            {{-- Currently on air --}}
            <div class="bg-white border border-gray-200 rounded-lg p-5">
                <div class="flex items-center gap-2 mb-4">
                    <span class="relative flex h-3 w-3">
                        <template x-if="sessionsData.some(s => s.active)">
                            <span>
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                                <span class="relative inline-flex h-3 w-3 rounded-full bg-red-500"></span>
                            </span>
                        </template>
                        <template x-if="!sessionsData.some(s => s.active)">
                            <span class="relative inline-flex h-3 w-3 rounded-full bg-gray-300"></span>
                        </template>
                    </span>
                    <h3 class="text-base font-semibold text-gray-800">{{ __('app.session.liveOperators') }}</h3>
                    <span class="text-xs text-gray-400 ml-1" x-text="'(' + sessionsData.filter(s => s.active).length + ')'"></span>
                </div>
                <template x-if="!sessionsData.some(s => s.active)">
                    <p class="text-sm text-gray-400">{{ __('app.session.liveNone') }}</p>
                </template>
                <template x-if="sessionsData.some(s => s.active)">
                    <div class="overflow-x-auto rounded border border-gray-200">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 border-b border-gray-200">
                                <tr>
                                    <th class="text-left px-4 py-2 font-medium text-gray-600">{{ __('app.session.columnCallsign') }}</th>
                                    <th class="text-left px-4 py-2 font-medium text-gray-600">{{ __('app.session.columnEvent') }}</th>
                                    <th class="text-left px-4 py-2 font-medium text-gray-600">{{ __('app.session.band') }}</th>
                                    <th class="text-left px-4 py-2 font-medium text-gray-600">{{ __('app.session.mode') }}</th>
                                    <th class="text-left px-4 py-2 font-medium text-gray-600">{{ __('app.session.columnStarted') }}</th>
                                    <th class="text-left px-4 py-2 font-medium text-gray-600">{{ __('app.session.columnDuration') }}</th>
                                    @if($isAdmin)<th class="w-20"></th>@endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <template x-for="s in sessionsData.filter(s => s.active)" :key="s.id">
                                    <tr class="bg-green-50/50">
                                        <td class="px-4 py-2 font-mono font-semibold text-gray-800" x-text="s.callsign"></td>
                                        <td class="px-4 py-2 font-mono text-indigo-700 text-xs" x-text="s.event_callsign || '—'"></td>
                                        <td class="px-4 py-2">
                                            <span class="px-1.5 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-700" x-text="s.band"></span>
                                        </td>
                                        <td class="px-4 py-2">
                                            <span class="px-1.5 py-0.5 rounded text-xs font-semibold text-white" :class="modeClass(s.mode)" x-text="s.mode"></span>
                                        </td>
                                        <td class="px-4 py-2 text-gray-600 whitespace-nowrap tabular-nums" x-text="fmtUtc(s.started_at)"></td>
                                        <td class="px-4 py-2 text-gray-500 tabular-nums" x-text="sessionsLiveDuration(s.started_at)"></td>
                                        @if($isAdmin)
                                        <td class="px-4 py-2 text-right">
                                            <button @click="sessionsForceEnd(s)" class="text-xs text-red-600 hover:underline">{{ __('app.session.forceEnd') }}</button>
                                        </td>
                                        @endif
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>

            {{-- Gantt chart --}}
            <div class="bg-white border border-gray-200 rounded-lg p-5">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-base font-semibold text-gray-800">{{ __('app.session.bandActivity') }}</h3>
                    <div class="flex items-center gap-2" x-show="sessionsGanttDays.length > 0">
                        <button @click="sessionsGanttBack()" :disabled="sessionsGanttDayIdx <= 0"
                                class="w-8 h-8 flex items-center justify-center rounded border border-gray-200 text-gray-500 hover:bg-gray-50 disabled:opacity-30 transition">&#8592;</button>
                        <span class="text-sm font-medium min-w-[9rem] text-center tabular-nums" x-text="sessionsGanttDateLabel"></span>
                        <button @click="sessionsGanttForward()" :disabled="sessionsGanttDayIdx >= sessionsGanttDays.length - 1"
                                class="w-8 h-8 flex items-center justify-center rounded border border-gray-200 text-gray-500 hover:bg-gray-50 disabled:opacity-30 transition">&#8594;</button>
                    </div>
                </div>
                <template x-if="sessionsGanttDays.length === 0">
                    <p class="text-sm text-gray-400">{{ __('app.session.noActivityYet') }}</p>
                </template>
                <template x-if="sessionsGanttDays.length > 0">
                    <div class="overflow-x-auto">
                        <div style="min-width:700px">
                            <div class="flex">
                                <div class="w-14 shrink-0"></div>
                                <div class="flex-1 flex">
                                    <template x-for="h in 24" :key="h">
                                        <div class="flex-1 text-center text-[10px] text-gray-400 font-mono" x-text="String(h-1).padStart(2,'0')"></div>
                                    </template>
                                </div>
                            </div>
                            <template x-for="band in sessionsGanttBands" :key="band">
                                <div class="flex border-t border-gray-100">
                                    <div class="w-14 shrink-0 text-xs font-mono font-semibold text-gray-600 flex items-center px-1" x-text="band"></div>
                                    <div class="flex-1 relative bg-gray-50/40" :style="`height:${sessionsGanttLaneCount(band) * 22 + 4}px`">
                                        <template x-for="h in 24" :key="'g'+h">
                                            <div class="absolute top-0 bottom-0 border-l border-gray-100" :style="`left:${(h-1)/24*100}%`"></div>
                                        </template>
                                        <template x-if="sessionsGanttIsToday">
                                            <div class="absolute top-0 bottom-0 w-0.5 bg-red-400 z-20" :style="`left:${sessionsGanttNowPct}%`"></div>
                                        </template>
                                        <template x-for="bar in sessionsGanttBars(band)" :key="bar.key">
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
                <div class="mt-3 flex flex-wrap gap-3" x-show="sessionsGanttUsedModes.length > 0">
                    <template x-for="[mode, color] in sessionsGanttUsedModes" :key="mode">
                        <span class="inline-flex items-center gap-1 text-[10px] text-gray-500">
                            <span class="w-3 h-2 rounded-sm inline-block" :style="`background:${color}`"></span>
                            <span x-text="mode"></span>
                        </span>
                    </template>
                </div>
            </div>

            {{-- Audit table --}}
            <div class="bg-white border border-gray-200 rounded-lg p-5">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                    <h3 class="text-base font-semibold text-gray-800">
                        {{ __('app.session.auditTitle') }}
                        <span class="font-normal text-gray-400 ml-1" x-text="`(${sessionsFiltered.length})`"></span>
                    </h3>
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="text-gray-400 text-xs font-medium uppercase tracking-wide">{{ __('app.session.filterFrom') }}</span>
                        <input type="datetime-local" x-model="sessionsFilterFrom"
                               class="h-7 border border-gray-300 rounded px-2 text-xs focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <span class="text-gray-400 text-xs font-medium uppercase tracking-wide">{{ __('app.session.filterTo') }}</span>
                        <input type="datetime-local" x-model="sessionsFilterTo"
                               class="h-7 border border-gray-300 rounded px-2 text-xs focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <div class="relative">
                            <select x-model="sessionsFilterBand"
                                    class="appearance-none h-7 border border-gray-300 rounded px-2 pr-6 text-xs focus:outline-none focus:ring-2 focus:ring-indigo-400">
                                <option value="">{{ __('app.session.filterAllBands') }}</option>
                                <template x-for="b in sessionsFilterBands" :key="b">
                                    <option :value="b" x-text="b"></option>
                                </template>
                            </select>
                            <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-1.5 text-gray-400">
                                <svg class="w-3 h-3" fill="none" viewBox="0 0 20 20"><path d="M6 8l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </span>
                        </div>
                        <div class="relative">
                            <select x-model="sessionsFilterMode"
                                    class="appearance-none h-7 border border-gray-300 rounded px-2 pr-6 text-xs focus:outline-none focus:ring-2 focus:ring-indigo-400">
                                <option value="">{{ __('app.session.filterAllModes') }}</option>
                                <template x-for="m in sessionsFilterModes" :key="m">
                                    <option :value="m" x-text="m"></option>
                                </template>
                            </select>
                            <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-1.5 text-gray-400">
                                <svg class="w-3 h-3" fill="none" viewBox="0 0 20 20"><path d="M6 8l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </span>
                        </div>
                        <button x-show="sessionsFilterFrom || sessionsFilterTo || sessionsFilterBand || sessionsFilterMode"
                                @click="sessionsFilterFrom=''; sessionsFilterTo=''; sessionsFilterBand=''; sessionsFilterMode=''"
                                class="text-xs text-gray-400 hover:text-red-500 transition">
                            &times; {{ __('app.session.clearFilter') }}
                        </button>
                    </div>
                </div>
                <template x-if="sessionsFiltered.length === 0">
                    <p class="text-sm text-gray-400">{{ __('app.session.auditNone') }}</p>
                </template>
                <template x-if="sessionsFiltered.length > 0">
                    <div class="overflow-x-auto rounded border border-gray-200">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 border-b border-gray-200">
                                <tr>
                                    <th class="text-left px-4 py-2 font-medium text-gray-600">{{ __('app.session.columnCallsign') }}</th>
                                    <th class="text-left px-4 py-2 font-medium text-gray-600">{{ __('app.session.columnEvent') }}</th>
                                    <th class="text-left px-4 py-2 font-medium text-gray-600">{{ __('app.session.band') }}</th>
                                    <th class="text-left px-4 py-2 font-medium text-gray-600">{{ __('app.session.mode') }}</th>
                                    <th class="text-left px-4 py-2 font-medium text-gray-600">{{ __('app.session.columnStarted') }}</th>
                                    <th class="text-left px-4 py-2 font-medium text-gray-600">{{ __('app.session.columnEnded') }}</th>
                                    <th class="text-left px-4 py-2 font-medium text-gray-600">{{ __('app.session.columnDuration') }}</th>
                                    @if($isAdmin)<th class="w-20"></th>@endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <template x-for="s in sessionsFiltered" :key="s.id">
                                    <tr :class="s.active ? 'bg-green-50' : 'hover:bg-gray-50'">
                                        <td class="px-4 py-2 font-mono font-semibold text-gray-800" x-text="s.callsign"></td>
                                        <td class="px-4 py-2 font-mono text-indigo-700 text-xs" x-text="s.event_callsign || '—'"></td>
                                        <td class="px-4 py-2">
                                            <span class="px-1.5 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-700" x-text="s.band"></span>
                                        </td>
                                        <td class="px-4 py-2">
                                            <span class="px-1.5 py-0.5 rounded text-xs font-semibold text-white" :class="modeClass(s.mode)" x-text="s.mode"></span>
                                        </td>
                                        <td class="px-4 py-2 text-gray-600 whitespace-nowrap tabular-nums" x-text="fmtUtc(s.started_at)"></td>
                                        <td class="px-4 py-2 whitespace-nowrap tabular-nums">
                                            <template x-if="s.active">
                                                <span class="inline-flex items-center gap-1 text-green-700 font-medium text-xs">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-green-500 animate-pulse"></span>
                                                    {{ __('app.session.active') }}
                                                </span>
                                            </template>
                                            <template x-if="!s.active">
                                                <span class="text-gray-600" x-text="fmtUtc(s.ended_at)"></span>
                                            </template>
                                        </td>
                                        <td class="px-4 py-2 text-gray-500 tabular-nums" x-text="s.duration_s ? fmtDuration(s.duration_s) : '—'"></td>
                                        @if($isAdmin)
                                        <td class="px-4 py-2 text-right">
                                            <button x-show="s.active" @click="sessionsForceEnd(s)"
                                                    class="text-xs text-red-600 hover:underline">{{ __('app.session.forceEnd') }}</button>
                                        </td>
                                        @endif
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- ── Logbook tab ─────────────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'logbook'" x-cloak>
        <div class="flex items-center gap-4 mb-4">
            <label class="inline-flex items-center gap-1.5 text-sm text-gray-700 cursor-pointer">
                <input type="radio" x-model="logbook.view" value="qso" @change="logbook.page = 1; loadLogbook()">
                <span>QSO Logs</span>
            </label>
            <label class="inline-flex items-center gap-1.5 text-sm text-gray-700 cursor-pointer">
                <input type="radio" x-model="logbook.view" value="swl" @change="logbook.page = 1; loadLogbook()">
                <span>SWL Logs</span>
            </label>
        </div>
        <div class="bg-white border border-gray-200 rounded-lg p-6 mb-6">
            <div class="flex flex-wrap gap-3 items-end">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Event</label>
                    <select x-model="logbook.eventId" @change="logbook.page = 1; loadLogbook()"
                            class="border border-gray-300 rounded px-2 py-2 text-sm w-28">
                        <option value="">All events</option>
                        @foreach($events as $event)
                        <option value="{{ $event->id }}">{{ $event->callsign }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Operator</label>
                    <select x-model="logbook.userId" @change="logbook.page = 1; loadLogbook()"
                            class="border border-gray-300 rounded px-2 py-2 text-sm w-28">
                        <option value="">All operators</option>
                        @foreach($users as $u)
                            @if($u->callsign())
                            <option value="{{ $u->id }}">{{ $u->callsign() }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">DX / SWL Call</label>
                    <input type="text" x-model="logbook.call"
                           @input="logbook.page = 1; loadLogbook()"
                           placeholder="HB9…"
                           class="border border-gray-300 rounded px-2 py-2 text-sm w-24 uppercase">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Date from</label>
                    <input type="date" x-model="logbook.dateFrom" @change="logbook.page = 1; loadLogbook()"
                           class="border border-gray-300 rounded px-2 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Date to</label>
                    <input type="date" x-model="logbook.dateTo" @change="logbook.page = 1; loadLogbook()"
                           class="border border-gray-300 rounded px-2 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Band</label>
                    <select x-model="logbook.band" @change="logbook.page = 1; loadLogbook()"
                            class="border border-gray-300 rounded px-2 py-2 text-sm w-24">
                        <option value="">All bands</option>
                        <option value="160m">160m</option>
                        <option value="80m">80m</option>
                        <option value="60m">60m</option>
                        <option value="40m">40m</option>
                        <option value="30m">30m</option>
                        <option value="20m">20m</option>
                        <option value="17m">17m</option>
                        <option value="15m">15m</option>
                        <option value="12m">12m</option>
                        <option value="10m">10m</option>
                        <option value="6m">6m</option>
                        <option value="2m">2m</option>
                        <option value="70cm">70cm</option>
                        <option value="13cm">13cm</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Mode</label>
                    <select x-model="logbook.mode" @change="logbook.page = 1; loadLogbook()"
                            class="border border-gray-300 rounded px-2 py-2 text-sm w-24">
                        <option value="">All modes</option>
                        <option value="CW">CW</option>
                        <option value="SSB">SSB</option>
                        <option value="FT8">FT8</option>
                        <option value="FT4">FT4</option>
                        <option value="RTTY">RTTY</option>
                        <option value="PSK31">PSK31</option>
                        <option value="AM">AM</option>
                        <option value="FM">FM</option>
                    </select>
                </div>
                <div class="relative" @click.outside="logbook.dxccOpen = false">
                    <label class="block text-xs font-medium text-gray-700 mb-1">DXCC Country</label>
                    <div class="relative">
                        <input type="text"
                               x-model="logbook.dxccQuery"
                               @focus="filterDxccSuggestions()"
                               @input="filterDxccSuggestions()"
                               @keydown.escape="logbook.dxccOpen = false"
                               placeholder="Country…"
                               class="border border-gray-300 rounded px-2 py-2 text-sm pr-6 w-32">
                        <button x-show="logbook.dxccNumber" @click="clearDxcc()"
                                class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-700 leading-none">&#x2715;</button>
                    </div>
                    <ul x-show="logbook.dxccOpen && logbook.dxccSuggestions.length > 0"
                        class="absolute z-50 bg-white border border-gray-200 rounded shadow-md mt-1 max-h-48 overflow-y-auto w-48 text-sm">
                        <template x-for="entity in logbook.dxccSuggestions" :key="entity.dxcc">
                            <li @click="selectDxcc(entity)" class="px-3 py-2 cursor-pointer hover:bg-indigo-50" x-text="entity.name"></li>
                        </template>
                    </ul>
                </div>
                <div class="self-end">
                    <button @click="loadLogbook()" class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700">
                        {{ __('app.admin.refresh') }}
                    </button>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-2 mb-3 px-1 text-sm text-gray-600" x-show="!logbook.loading || logbook.total > 0">
            <span class="font-semibold text-gray-800" x-text="logbook.total"></span>
            <span x-text="logbook.view === 'swl' ? 'SWL logs' : 'QSOs'"></span>
            <template x-if="logbookIsFiltered && logbook.totalAll > 0 && logbook.totalAll !== logbook.total">
                <span class="text-gray-400">(<span x-text="logbook.totalAll"></span> total without filter)</span>
            </template>
        </div>

        <div class="bg-white border border-gray-200 rounded-lg overflow-hidden">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium text-gray-600" x-text="logbook.view === 'swl' ? 'SWL Call' : 'Call'"></th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Band</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Mode</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Date / Time</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Event</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Operator</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <template x-if="logbook.loading">
                        <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Loading...</td></tr>
                    </template>
                    <template x-if="!logbook.loading && logbook.data.length === 0">
                        <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400" x-text="logbook.view === 'swl' ? 'No SWL logs found.' : 'No QSOs found.'"></td></tr>
                    </template>
                </tbody>
                <template x-if="logbook.view === 'qso'">
                <template x-for="qso in logbook.data" :key="qso.id">
                    <tbody class="divide-y divide-gray-100">
                        <tr>
                            <td class="px-4 py-3 font-mono font-bold text-gray-900 relative">
                                <span x-text="qso.call"></span>
                                <template x-if="qso.swl_entries && qso.swl_entries.length > 0">
                                    <span class="absolute w-0.5 bg-blue-300" style="left:1.5rem;top:50%;bottom:0;"></span>
                                </template>
                            </td>
                            <td class="px-4 py-3 text-gray-600" x-text="qso.band"></td>
                            <td class="px-4 py-3 text-gray-600" x-text="qso.mode"></td>
                            <td class="px-4 py-3 text-gray-600" x-text="qso.qso_date ? qso.qso_date.substring(0, 16) : '—'"></td>
                            <td class="px-4 py-3 text-gray-600" x-text="qso.event?.callsign || '—'"></td>
                            <td class="px-4 py-3 text-gray-600" x-text="qso.user?.callsign || '—'"></td>
                            <td class="px-4 py-2.5 text-right whitespace-nowrap">
                                <template x-if="qso.profile_id === currentProfileId || isAdmin">
                                    <button @click="openQsoSwlModal(qso.id)"
                                            class="text-blue-500 hover:text-blue-700 p-1 rounded hover:bg-blue-50"
                                            title="{{ __('app.swlEntry.addSwl') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M3 18v-6a9 9 0 0 1 18 0v6"/>
                                            <path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3z"/>
                                            <path d="M3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/>
                                        </svg>
                                    </button>
                                </template>
                            </td>
                        </tr>
                        <template x-for="(swl, swlIdx) in (qso.swl_entries || [])" :key="swl.id">
                            <tr class="bg-blue-50">
                                <td colspan="7" class="py-1.5 pr-4 text-xs">
                                    <div class="relative flex items-center" style="padding-left:2.5rem;">
                                        <div class="absolute top-0 w-0.5 bg-blue-300"
                                             :style="`left:1.5rem;bottom:${swlIdx < qso.swl_entries.length - 1 ? '0' : '50%'}`"></div>
                                        <div class="absolute h-0.5 bg-blue-300" style="left:1.5rem;top:50%;width:1rem;transform:translateY(-50%)"></div>
                                        <span class="inline-flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                            <span class="bg-blue-100 text-blue-600 font-semibold px-1.5 py-0.5 rounded">SWL</span>
                                            <span class="font-mono font-semibold text-blue-700" x-text="swl.swl_call"></span>
                                            <template x-if="swl.swl_name">
                                                <span class="text-blue-500" x-text="'— ' + swl.swl_name"></span>
                                            </template>
                                            <template x-if="swl.swl_qth">
                                                <span class="text-blue-400" x-text="'(' + swl.swl_qth + ')'"></span>
                                            </template>
                                            <template x-if="swl.rst_rcvd">
                                                <span class="text-gray-500">RST <span class="font-mono" x-text="swl.rst_rcvd"></span></span>
                                            </template>
                                            <template x-if="swl.swl_country">
                                                <span class="text-gray-500" x-text="swl.swl_country"></span>
                                            </template>
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </template>
                </template>
                <template x-if="logbook.view === 'swl'">
                <template x-for="swl in logbook.data" :key="swl.id">
                    <tbody class="divide-y divide-gray-100">
                        <tr>
                            <td class="px-4 py-3 relative" colspan="6">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <span class="font-mono font-bold text-blue-700" x-text="swl.swl_call"></span>
                                    <template x-if="swl.swl_name">
                                        <span class="text-blue-500 text-xs" x-text="'— ' + swl.swl_name"></span>
                                    </template>
                                    <template x-if="swl.swl_qth">
                                        <span class="text-blue-400 text-xs" x-text="'(' + swl.swl_qth + ')'"></span>
                                    </template>
                                    <template x-if="swl.rst_rcvd">
                                        <span class="text-gray-500 text-xs">RST <span class="font-mono" x-text="swl.rst_rcvd"></span></span>
                                    </template>
                                    <template x-if="swl.swl_country">
                                        <span class="text-gray-500 text-xs" x-text="swl.swl_country"></span>
                                    </template>
                                </div>
                                <template x-if="swl.qso">
                                    <span class="absolute w-0.5 bg-gray-300" style="left:1.5rem;top:50%;bottom:0;"></span>
                                </template>
                            </td>
                            <td class="px-4 py-2.5"></td>
                        </tr>
                        <template x-if="swl.qso">
                            <tr class="bg-gray-50">
                                <td colspan="7" class="py-1.5 pr-4 text-xs">
                                    <div class="relative flex items-center" style="padding-left:2.5rem;">
                                        <div class="absolute top-0 w-0.5 bg-gray-300" style="left:1.5rem;bottom:50%;"></div>
                                        <div class="absolute h-0.5 bg-gray-300" style="left:1.5rem;top:50%;width:1rem;transform:translateY(-50%)"></div>
                                        <span class="inline-flex flex-wrap items-center gap-x-3 gap-y-0.5">
                                            <span class="bg-gray-200 text-gray-600 font-semibold px-1.5 py-0.5 rounded">QSO</span>
                                            <span class="font-mono font-semibold text-gray-800" x-text="swl.qso.call"></span>
                                            <span class="text-gray-500" x-text="swl.qso.band"></span>
                                            <span class="text-gray-500" x-text="swl.qso.mode"></span>
                                            <span class="text-gray-500" x-text="swl.qso.qso_date ? swl.qso.qso_date.substring(0, 16) : '—'"></span>
                                            <span class="text-gray-500" x-text="swl.qso.event?.callsign || '—'"></span>
                                            <span class="text-gray-500" x-text="swl.qso.user?.callsign || '—'"></span>
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </template>
                </template>
            </table>
            <div x-show="logbook.last_page > 1" class="px-4 py-3 bg-gray-50 border-t border-gray-100 flex items-center justify-between text-sm text-gray-600">
                <span>{{ __('app.admin.page') }} <span x-text="logbook.current_page"></span> {{ __('app.admin.of') }} <span x-text="logbook.last_page"></span> &mdash; <span x-text="logbook.total"></span> <span x-text="logbook.view === 'swl' ? 'SWL logs' : 'QSOs'"></span></span>
                <div class="flex gap-2">
                    <button @click="logbook.page--; loadLogbook()" :disabled="logbook.current_page <= 1"
                            class="px-3 py-1 rounded border border-gray-300 hover:bg-gray-100 disabled:opacity-40 disabled:cursor-not-allowed">&#8592;</button>
                    <button @click="logbook.page++; loadLogbook()" :disabled="logbook.current_page >= logbook.last_page"
                            class="px-3 py-1 rounded border border-gray-300 hover:bg-gray-100 disabled:opacity-40 disabled:cursor-not-allowed">&#8594;</button>
                </div>
            </div>
        </div>
    </div>

{{-- ── Per-QSO Add SWL Modal ──────────────────────────────────────────────── --}}
<div x-show="qsoSwlModal.open" x-cloak
     class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
     @keydown.escape.window="qsoSwlModal.open = false">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md p-6 space-y-4">
        <h2 class="text-lg font-semibold text-gray-800">{{ __('app.swlEntry.addSwl') }}</h2>
        <div class="grid grid-cols-2 gap-3">
            <div class="col-span-2">
                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlCall') }} <span class="text-red-500">*</span></label>
                <input x-model="qsoSwlModal.swl_call" type="text"
                       @input="qsoSwlModal.swl_call = $event.target.value.toUpperCase(); qsoSwlModal.error = ''"
                       placeholder="{{ __('app.logbook.swlPlaceholder') }}"
                       class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-400 focus:border-blue-400 font-mono uppercase"
                       :class="qsoSwlModal.error ? 'border-red-400' : 'border-gray-300'">
                <p x-show="qsoSwlModal.error" x-text="qsoSwlModal.error" class="text-xs text-red-500 mt-1"></p>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlRstRcvd') }}</label>
                <input x-model="qsoSwlModal.rst_rcvd" type="text" maxlength="10"
                       class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-400">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlName') }}</label>
                <input x-model="qsoSwlModal.swl_name" type="text" maxlength="120"
                       class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-400">
            </div>
            <div class="col-span-2">
                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.logbook.swlQth') }}</label>
                <input x-model="qsoSwlModal.swl_qth" type="text" maxlength="120"
                       class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-400">
            </div>
        </div>
        <div class="flex justify-end gap-2 pt-1">
            <button @click="qsoSwlModal.open = false"
                    class="px-4 py-2 rounded border border-gray-300 text-sm text-gray-700 hover:bg-gray-50">{{ __('app.logbook.cancel') }}</button>
            <button @click="submitQsoSwl()" :disabled="qsoSwlModal.saving || !qsoSwlModal.swl_call.trim()"
                    class="px-4 py-2 rounded bg-blue-600 text-white text-sm font-medium hover:bg-blue-700 disabled:opacity-50">
                <span x-show="!qsoSwlModal.saving">{{ __('app.logbook.swlAdd') }}</span>
                <span x-show="qsoSwlModal.saving">{{ __('app.logbook.saving') }}</span>
            </button>
        </div>
    </div>
</div>

</div>
@endsection

@push('scripts')
@php
    $now = now();
    $sessionsEventOptions = $events->map(function($ev) use ($now) {
        $status = $ev->start_date->lte($now) && !$ev->end_date->lt($now) ? 'running' : ($ev->end_date->lt($now) ? 'ended' : 'planned');
        return ['id' => $ev->id, 'callsign' => $ev->callsign, 'name' => $ev->name, 'status' => $status];
    })->filter(fn($ev) => $ev['status'] !== 'planned')->values();
    $sessionsDefaultIds = $events->filter(function($ev) use ($now) {
        return $ev->start_date->lte($now) && !$ev->end_date->lt($now);
    })->pluck('id')->values();
@endphp
<script>
const currentProfileId = @js(auth()->user()->profile?->id);
const isAdmin = @js($isAdmin);

function activityPanel() {
    return {
        activeTab: 'stats',

        // ── Stats
        statsEventId: '',
        statsLoading: false,
        statsError: '',
        stats: { bands: [], modes: [], totalQsos: 0 },
        statsOperators: [],
        statsActivity: [],

        // ── Sessions
        _sessionsEventOptions: @js($sessionsEventOptions),
        sessionsEventIds: @js($sessionsDefaultIds),
        sessionsData: [],
        sessionsFilterFrom: '',
        sessionsFilterTo: '',
        sessionsFilterBand: '',
        sessionsFilterMode: '',
        sessionsGanttDays: [],
        sessionsGanttDayIdx: 0,
        sessionsGanttBands: [],
        sessionsGanttNowPct: 0,
        _sessionsGanttIv: null,
        _sessionsGanttBarsCache: {},
        _sessionsInitLoaded: false,

        // ── Logbook
        logbook: {
            view: 'qso',
            eventId: '', userId: '', call: '', dateFrom: '', dateTo: '', band: '', mode: '',
            dxccQuery: '', dxccNumber: null, dxccCountriesList: [], dxccSuggestions: [], dxccOpen: false,
            data: [], loading: false, page: 1, current_page: 1, last_page: 1, total: 0, totalAll: 0,
        },
        _logbookInitLoaded: false,

        // ── Per-QSO SWL modal
        qsoSwlModal: {
            open: false, qsoId: null,
            swl_call: '', rst_rcvd: '', swl_name: '', swl_qth: '',
            saving: false, error: '',
        },

        init() {
            const hash = window.location.hash.slice(1);
            if (['stats','sessions','logbook'].includes(hash)) this.activeTab = hash;
            window.addEventListener('hashchange', () => {
                const h = window.location.hash.slice(1);
                if (['stats','sessions','logbook'].includes(h)) this.activeTab = h;
            });

            this.$watch('activeTab', (tab) => {
                window.location.hash = tab;
                this.onTabActivated(tab);
            });

            // $watch only fires on later changes, not for the value already
            // set above from the URL hash — run once here so deep-linking to
            // e.g. #logbook or #sessions actually loads that tab's data.
            this.onTabActivated(this.activeTab);

            this._sessionsGanttIv = setInterval(() => {
                const d = new Date();
                this.sessionsGanttNowPct = (d.getUTCHours() + d.getUTCMinutes() / 60) / 24 * 100;
            }, 60000);
        },

        onTabActivated(tab) {
            if (tab === 'stats') {
                this.loadStats();
            }
            if (tab === 'sessions' && !this._sessionsInitLoaded) {
                this._sessionsInitLoaded = true;
                if (this.sessionsEventIds.length > 0) this.sessionsLoad();
            }
            if (tab === 'logbook' && !this._logbookInitLoaded) {
                this._logbookInitLoaded = true;
                this.loadDxccCountries();
                this.loadLogbook();
            }
        },

        async apiFetch(url, options = {}) {
            const headers = { ...options.headers };
            if (options.body && !(options.body instanceof FormData)) headers['Content-Type'] = 'application/json';
            headers['Accept']       = 'application/json';
            headers['X-CSRF-TOKEN'] = document.querySelector('meta[name=csrf-token]')?.content ?? '';
            const res = await fetch(url, { ...options, headers });
            if (!res.ok) { const d = await res.json().catch(() => ({})); throw new Error(d.message || 'API Error'); }
            return res.json();
        },

        // ── Stats
        async loadStats() {
            this.statsLoading = true;
            this.statsError = '';
            const q = this.statsEventId ? `?event_id=${this.statsEventId}` : '';
            const errors = [];
            const [bmRes, opRes, acRes] = await Promise.allSettled([
                this.apiFetch('{{ route('dashboard.activity.stats.band-mode') }}' + q),
                this.apiFetch('{{ route('dashboard.activity.stats.operators') }}' + q),
                this.apiFetch('{{ route('dashboard.activity.stats.activity') }}' + q),
            ]);
            if (bmRes.status === 'fulfilled') { this.stats = bmRes.value; } else { errors.push('band/mode: ' + bmRes.reason); }
            if (opRes.status === 'fulfilled') { this.statsOperators = opRes.value; } else { errors.push('operators: ' + opRes.reason); }
            if (acRes.status === 'fulfilled') { this.statsActivity = acRes.value; } else { errors.push('activity: ' + acRes.reason); }
            if (errors.length) this.statsError = 'Failed to load: ' + errors.join('; ');
            this.statsLoading = false;
        },

        get statsTotalQsos() { return this.stats.totalQsos || 0; },

        // ── Sessions
        sessionsToggleEvent(id) {
            const idx = this.sessionsEventIds.indexOf(id);
            if (idx >= 0) this.sessionsEventIds.splice(idx, 1); else this.sessionsEventIds.push(id);
            this.sessionsLoad();
        },
        sessionsSelectAll()  { this.sessionsEventIds = this._sessionsEventOptions.map(e => e.id); this.sessionsLoad(); },
        sessionsSelectNone() { this.sessionsEventIds = []; this.sessionsData = []; this.sessionsGanttDays = []; this.sessionsGanttBands = []; this._sessionsGanttBarsCache = {}; },

        async sessionsLoad() {
            this.sessionsData = []; this.sessionsGanttDays = []; this.sessionsGanttBands = []; this._sessionsGanttBarsCache = {};
            if (this.sessionsEventIds.length === 0) return;
            try {
                this.sessionsData = await this.apiFetch(`{{ route('dashboard.activity.sessions.index') }}?event_ids=${this.sessionsEventIds.join(',')}`);
                this.sessionsRebuildGantt();
            } catch (e) { alert(e.message); }
        },

        async sessionsForceEnd(s) {
            if (!confirm('{{ addslashes(__('app.session.forceEndConfirm')) }}')) return;
            try {
                await this.apiFetch(`/admin/sessions/${s.id}/force-end`, { method: 'POST', body: '{}' });
                await this.sessionsLoad();
            } catch (e) { alert(e.message); }
        },

        sessionsLiveDuration(isoStart) {
            const diff = Math.floor((Date.now() - new Date(isoStart).getTime()) / 1000);
            return `${String(Math.floor(diff / 3600)).padStart(2,'0')}:${String(Math.floor((diff % 3600) / 60)).padStart(2,'0')}`;
        },

        _GANTT_IARU: ['160m','80m','60m','40m','30m','20m','17m','15m','12m','10m','6m','2m','70cm','13cm'],
        _GANTT_COLORS: { CW:'#3b82f6', SSB:'#22c55e', USB:'#4ade80', LSB:'#10b981', FT8:'#9333ea', FT4:'#4f46e5', RTTY:'#f97316', PSK31:'#ec4899', DIGI:'#f43f5e', FM:'#14b8a6', AM:'#eab308' },

        sessionsRebuildGantt() {
            const daySet = new Set();
            for (const s of this.sessionsData) {
                daySet.add(new Date(s.started_at).toISOString().slice(0,10));
                daySet.add((s.ended_at ? new Date(s.ended_at) : new Date()).toISOString().slice(0,10));
            }
            this.sessionsGanttDays = [...daySet].sort();
            this.sessionsGanttDayIdx = Math.max(0, this.sessionsGanttDays.length - 1);
            const sessionBands = new Set(this.sessionsData.map(s => s.band));
            this.sessionsGanttBands = this._GANTT_IARU.filter(b => sessionBands.has(b));
            const d = new Date();
            this.sessionsGanttNowPct = (d.getUTCHours() + d.getUTCMinutes() / 60) / 24 * 100;
            this._sessionsGanttBarsCache = {};
        },

        get sessionsFiltered() {
            const from = this.sessionsFilterFrom ? new Date(this.sessionsFilterFrom + ':00Z').getTime() : null;
            const to   = this.sessionsFilterTo   ? new Date(this.sessionsFilterTo   + ':00Z').getTime() : null;
            return this.sessionsData.filter(s => {
                const t = new Date(s.started_at).getTime();
                if (from && t < from) return false;
                if (to   && t > to)   return false;
                if (this.sessionsFilterBand && s.band !== this.sessionsFilterBand) return false;
                if (this.sessionsFilterMode && s.mode !== this.sessionsFilterMode) return false;
                return true;
            });
        },
        get sessionsFilterBands() { return [...new Set(this.sessionsData.map(s => s.band).filter(Boolean))].sort(); },
        get sessionsFilterModes() { return [...new Set(this.sessionsData.map(s => s.mode).filter(Boolean))].sort(); },
        get sessionsGanttSelectedDay() { return this.sessionsGanttDays[this.sessionsGanttDayIdx] || ''; },
        get sessionsGanttIsToday()    { return this.sessionsGanttSelectedDay === new Date().toISOString().slice(0,10); },
        get sessionsGanttDateLabel()  {
            if (!this.sessionsGanttSelectedDay) return '';
            return this.sessionsGanttSelectedDay === new Date().toISOString().slice(0,10)
                ? this.sessionsGanttSelectedDay + ' (today)' : this.sessionsGanttSelectedDay;
        },
        get sessionsGanttUsedModes() {
            return [...new Set(this.sessionsData.map(x => x.mode))].sort().map(m => [m, this._GANTT_COLORS[m] || '#9ca3af']);
        },
        sessionsGanttBack()    { if (this.sessionsGanttDayIdx > 0) { this.sessionsGanttDayIdx--; this._sessionsGanttBarsCache = {}; } },
        sessionsGanttForward() { if (this.sessionsGanttDayIdx < this.sessionsGanttDays.length - 1) { this.sessionsGanttDayIdx++; this._sessionsGanttBarsCache = {}; } },
        sessionsGanttBars(band) {
            const key = this.sessionsGanttSelectedDay + ':' + band;
            if (!this._sessionsGanttBarsCache[key]) this._sessionsGanttBarsCache[key] = this._sessionsComputeBars(band);
            return this._sessionsGanttBarsCache[key];
        },
        sessionsGanttLaneCount(band) {
            const bars = this.sessionsGanttBars(band);
            return bars.length === 0 ? 1 : Math.max(...bars.map(b => b.lane)) + 1;
        },
        _sessionsComputeBars(band) {
            const day = this.sessionsGanttSelectedDay;
            if (!day) return [];
            const dayStart = new Date(day + 'T00:00:00Z').getTime();
            const dayEnd   = dayStart + 86400000;
            const now      = Date.now();
            const bars = this.sessionsData
                .filter(s => s.band === band && s.started_at_ms < dayEnd && (s.active ? now : (s.ended_at_ms || now)) > dayStart)
                .map((s, i) => {
                    const sEnd = s.active ? now : (s.ended_at_ms || now);
                    const cs   = Math.max(s.started_at_ms, dayStart);
                    const ce   = Math.min(sEnd, dayEnd);
                    const t0 = new Date(s.started_at).toISOString().slice(11,16);
                    const t1 = s.active ? 'now' : new Date(s.ended_at).toISOString().slice(11,16);
                    return {
                        key: band + '-' + i + '-' + s.started_at_ms,
                        left: (cs - dayStart) / 86400000 * 100,
                        width: Math.max((ce - cs) / 86400000 * 100, 0.4),
                        _cs: cs, _ce: ce,
                        color: this._GANTT_COLORS[s.mode] || '#9ca3af',
                        label: s.mode + ' ' + s.callsign + (s.event_callsign ? ' [' + s.event_callsign + ']' : ''),
                        tooltip: s.callsign + ' · ' + s.band + ' · ' + s.mode + ' · ' + (s.event_callsign || '') + ' • ' + t0 + '–' + t1 + ' UTC',
                        active: s.active,
                        lane: 0,
                    };
                });
            const lanes = [];
            for (const bar of bars) {
                let placed = false;
                for (let l = 0; l < lanes.length; l++) {
                    if (bar._cs >= lanes[l]) { bar.lane = l; lanes[l] = bar._ce; placed = true; break; }
                }
                if (!placed) { bar.lane = lanes.length; lanes.push(bar._ce); }
            }
            return bars;
        },

        fmtUtc(iso) {
            if (!iso) return '—';
            return new Date(iso).toLocaleString('en-GB', { dateStyle: 'short', timeStyle: 'short', timeZone: 'UTC' });
        },
        fmtDuration(seconds) {
            const h = Math.floor(seconds / 3600);
            const m = Math.floor((seconds % 3600) / 60);
            const s = seconds % 60;
            if (h > 0) return `${h}h ${String(m).padStart(2,'0')}m`;
            if (m > 0) return `${m}m ${String(s).padStart(2,'0')}s`;
            return `${s}s`;
        },
        modeClass(mode) {
            const map = { CW:'bg-blue-500', SSB:'bg-green-500', USB:'bg-green-400', LSB:'bg-emerald-500', FT8:'bg-purple-500', FT4:'bg-violet-500', RTTY:'bg-orange-500', PSK31:'bg-pink-500', DIGI:'bg-rose-500', FM:'bg-teal-500', AM:'bg-yellow-500' };
            return map[mode] ?? 'bg-gray-400';
        },

        get logbookIsFiltered() {
            return !!(this.logbook.eventId || this.logbook.userId || this.logbook.call ||
                      this.logbook.dateFrom || this.logbook.dateTo || this.logbook.band ||
                      this.logbook.mode || this.logbook.dxccNumber);
        },

        // ── Logbook
        async loadLogbook() {
            this.logbook.loading = true;
            const wasFiltered = this.logbookIsFiltered;
            try {
                const params = new URLSearchParams({ page: this.logbook.page, view: this.logbook.view });
                if (this.logbook.eventId)   params.set('event_id',  this.logbook.eventId);
                if (this.logbook.userId)     params.set('user_id',   this.logbook.userId);
                if (this.logbook.dateFrom)   params.set('date_from', this.logbook.dateFrom);
                if (this.logbook.dateTo)     params.set('date_to',   this.logbook.dateTo);
                if (this.logbook.call)       params.set('call',      this.logbook.call);
                if (this.logbook.band)       params.set('band',      this.logbook.band);
                if (this.logbook.mode)       params.set('mode',      this.logbook.mode);
                if (this.logbook.dxccNumber) params.set('dxcc',      this.logbook.dxccNumber);
                const res = await this.apiFetch(`{{ route('dashboard.activity.logbook.index') }}?${params}`);
                this.logbook.data         = res.data         ?? [];
                this.logbook.current_page = res.current_page ?? 1;
                this.logbook.last_page    = res.last_page    ?? 1;
                this.logbook.total        = res.total        ?? 0;
                if (!wasFiltered) this.logbook.totalAll = res.total ?? 0;
            } catch (e) { console.error('Failed to load logbook:', e); }
            finally { this.logbook.loading = false; }
        },

        async loadDxccCountries() {
            if (this.logbook.dxccCountriesList.length > 0) return;
            try { this.logbook.dxccCountriesList = await this.apiFetch('{{ route('dashboard.activity.logbook.dxcc-countries') }}'); }
            catch (e) { console.error('Failed to load DXCC countries:', e); }
        },
        filterDxccSuggestions() {
            const q = this.logbook.dxccQuery.toLowerCase().trim();
            this.logbook.dxccSuggestions = q
                ? this.logbook.dxccCountriesList.filter(e => e.name.toLowerCase().includes(q)).slice(0, 20)
                : this.logbook.dxccCountriesList.slice(0, 20);
            this.logbook.dxccOpen = true;
        },
        selectDxcc(entity) {
            this.logbook.dxccQuery  = entity.name;
            this.logbook.dxccNumber = entity.dxcc;
            this.logbook.dxccOpen   = false;
            this.logbook.page       = 1;
            this.loadLogbook();
        },
        clearDxcc() {
            this.logbook.dxccQuery  = '';
            this.logbook.dxccNumber = null;
            this.logbook.dxccOpen   = false;
            this.logbook.page       = 1;
            this.loadLogbook();
        },

        openQsoSwlModal(qsoId) {
            this.qsoSwlModal = { open: true, qsoId, swl_call: '', rst_rcvd: '', swl_name: '', swl_qth: '', saving: false, error: '' };
        },
        async submitQsoSwl() {
            if (!this.qsoSwlModal.swl_call.trim()) return;
            this.qsoSwlModal.saving = true;
            this.qsoSwlModal.error  = '';
            try {
                const data = await this.apiFetch(`/dashboard/qso/${this.qsoSwlModal.qsoId}/swl`, {
                    method: 'POST',
                    body: JSON.stringify({
                        swl_call: this.qsoSwlModal.swl_call,
                        rst_rcvd: this.qsoSwlModal.rst_rcvd  || null,
                        swl_name: this.qsoSwlModal.swl_name  || null,
                        swl_qth:  this.qsoSwlModal.swl_qth   || null,
                    }),
                });
                const qso = this.logbook.data.find(q => q.id === this.qsoSwlModal.qsoId);
                if (qso) qso.swl_entries.push({ id: data.id, swl_call: data.call, rst_rcvd: this.qsoSwlModal.rst_rcvd || null, swl_name: this.qsoSwlModal.swl_name || null, swl_qth: this.qsoSwlModal.swl_qth || null, swl_country: null });
                this.qsoSwlModal.open = false;
            } catch (e) {
                this.qsoSwlModal.error = e.message || '{{ addslashes(__('app.logbook.saveError')) }}';
            }
            this.qsoSwlModal.saving = false;
        },
    };
}
</script>
@endpush
