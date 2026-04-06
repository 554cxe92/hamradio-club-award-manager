@extends('layouts.app')
@section('title', __('app.home.title') . ' — ' . env('CLUB_NAME', 'HB9VC Award Logbook'))

@section('content')
<div class="max-w-5xl mx-auto px-3 sm:px-4 py-6 sm:py-10 space-y-6 sm:space-y-8">

    {{-- Hero --}}
    <div class="text-center space-y-1 sm:space-y-2">
        <h1 class="text-2xl sm:text-4xl font-bold tracking-tight text-gray-900">
            {{ env('CLUB_NAME', 'RACS Radioclub') }} Award Logbook
        </h1>
        <p class="text-sm sm:text-xl text-gray-500">{{ __('app.home.eventsSubtitle') }}</p>
    </div>

    {{-- Events table --}}
    <div>
        <h2 class="text-lg sm:text-2xl font-bold text-gray-900 mb-1">{{ __('app.home.eventsTitle') }}</h2>

        @if($events->isEmpty())
            <p class="text-sm text-gray-400">{{ __('app.home.noEvents') }}</p>
        @else
            {{-- Mobile card view --}}
            <div class="sm:hidden space-y-3">
                @foreach($events as $ev)
                    <a href="{{ route('event.show', $ev['slug']) }}"
                       class="block bg-white border border-gray-200 rounded-xl p-4 active:bg-gray-50 transition">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                @if($ev['isOnAir'])
                                    <span class="relative flex h-2.5 w-2.5 flex-shrink-0">
                                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                                        <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-red-500"></span>
                                    </span>
                                @elseif($ev['status'] === 'running')
                                    <span class="h-2.5 w-2.5 rounded-full bg-green-500 flex-shrink-0"></span>
                                @else
                                    <span class="h-2.5 w-2.5 rounded-full bg-gray-300 flex-shrink-0"></span>
                                @endif
                                <span class="font-mono font-bold text-blue-700">{{ $ev['callsign'] }}</span>
                            </div>
                            @if($ev['status'] === 'running')
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-green-100 text-green-800">{{ __('app.home.statusRunning') }}</span>
                            @elseif($ev['status'] === 'ended')
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-gray-100 text-gray-600">{{ __('app.home.statusEnded') }}</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-medium border border-gray-200 text-gray-500">{{ __('app.home.statusPlanned') }}</span>
                            @endif
                        </div>
                        <p class="text-xs text-gray-500 truncate">{{ $ev['name'] }}</p>
                        <div class="flex items-center justify-between mt-2 text-[10px] text-gray-400">
                            <span>{{ $ev['startDate']->format('d.m.Y') }} – {{ $ev['endDate']->format('d.m.Y') }}</span>
                            <span>{{ $ev['logsCount'] }} QSOs</span>
                        </div>
                    </a>
                @endforeach
            </div>

            {{-- Desktop table view --}}
            <div class="hidden sm:block rounded-lg border border-gray-200 overflow-hidden shadow-sm">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr>
                            <th class="text-left px-4 py-3 font-medium text-gray-600">{{ __('app.home.tableCallsign') }}</th>
                            <th class="text-left px-4 py-3 font-medium text-gray-600">{{ __('app.home.tableName') }}</th>
                            <th class="text-left px-4 py-3 font-medium text-gray-600 hidden md:table-cell">{{ __('app.home.tableDates') }}</th>
                            <th class="text-right px-4 py-3 font-medium text-gray-600 hidden lg:table-cell">{{ __('app.home.tableDays') }}</th>
                            <th class="text-right px-4 py-3 font-medium text-gray-600">{{ __('app.home.tableLogs') }}</th>
                            <th class="text-left px-4 py-3 font-medium text-gray-600">{{ __('app.home.tableStatus') }}</th>
                            <th class="w-10 px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($events as $ev)
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="px-4 py-3">
                                    <a href="{{ route('event.show', $ev['slug']) }}"
                                       class="font-mono font-bold text-blue-700 hover:underline flex items-center gap-2">
                                        @if($ev['isOnAir'])
                                            <div class="relative flex h-3 w-3 flex-shrink-0" title="{{ __('app.event.onAirTooltip') }}">
                                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                                                <span class="relative inline-flex rounded-full h-3 w-3 bg-red-500 shadow-[0_0_5px_rgba(239,68,68,0.7)]"></span>
                                            </div>
                                        @elseif($ev['status'] === 'running')
                                            <div class="h-3 w-3 rounded-full bg-green-500 shadow-[0_0_3px_rgba(34,197,94,0.5)] flex-shrink-0" title="{{ __('app.event.idleTooltip') }}"></div>
                                        @else
                                            <div class="h-3 w-3 rounded-full bg-gray-300 flex-shrink-0" title="{{ __('app.home.status' . ucfirst($ev['status'])) }}"></div>
                                        @endif
                                        {{ $ev['callsign'] }}
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-gray-500 max-w-xs truncate">
                                    {{ $ev['name'] }}
                                </td>
                                <td class="px-4 py-3 hidden md:table-cell text-gray-500 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                        </svg>
                                        {{ $ev['startDate']->format('d.m.Y') }} – {{ $ev['endDate']->format('d.m.Y') }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 hidden lg:table-cell text-right text-gray-500 tabular-nums">
                                    {{ $ev['days'] }}
                                </td>
                                <td class="px-4 py-3 text-right text-gray-500 tabular-nums">
                                    {{ $ev['logsCount'] }}
                                </td>
                                <td class="px-4 py-3">
                                    @if($ev['status'] === 'running')
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">{{ __('app.home.statusRunning') }}</span>
                                    @elseif($ev['status'] === 'ended')
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">{{ __('app.home.statusEnded') }}</span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium border border-gray-200 text-gray-500">{{ __('app.home.statusPlanned') }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a href="{{ route('event.show', $ev['slug']) }}" class="text-gray-400 hover:text-gray-700">→</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

</div>
@endsection
