@extends('layouts.app')
@section('title', __('app.dashboard.allUploads'))

@section('content')
<div class="max-w-4xl mx-auto px-4 py-10 space-y-6">

    <div>
        <h1 class="text-2xl font-bold text-gray-900">{{ __('app.dashboard.allUploads') }}</h1>
        <p class="text-sm text-gray-500 mt-1">All ADIF files uploaded by <strong>{{ auth()->user()->callsign() }}</strong></p>
    </div>

    @if(session('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">
            {{ session('success') }}
        </div>
    @endif

    @if($logs->isEmpty())
        <p class="text-sm text-gray-400">{{ __('app.dashboard.noUploads') }}</p>
    @else
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="text-left px-4 py-3 font-medium text-gray-600">{{ __('app.dashboard.filename') }}</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-600 hidden sm:table-cell">{{ __('app.logbook.event') }}</th>
                        <th class="text-right px-4 py-3 font-medium text-gray-600">{{ __('app.dashboard.qsoCount') }}</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-600 hidden md:table-cell">{{ __('app.dashboard.uploadedAt') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($logs as $log)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-mono text-xs text-gray-700 max-w-xs truncate">{{ $log->filename }}</td>
                            <td class="px-4 py-3 hidden sm:table-cell text-gray-600">{{ $log->event?->callsign ?? '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $log->qsos_count }}</td>
                            <td class="px-4 py-3 hidden md:table-cell text-gray-500">{{ $log->uploaded_at->format('d.m.Y H:i') }}</td>
                            <td class="px-4 py-3 text-right">
                                <form method="POST" action="{{ route('dashboard.uploads.destroy', $log) }}"
                                      onsubmit="return confirm('{{ __('app.dashboard.deleteConfirm', ['file' => $log->filename, 'count' => $log->qsos_count]) }}')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="text-gray-400 hover:text-red-600 transition"
                                            title="{{ __('app.dashboard.delete') }}">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                  d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                        </svg>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <a href="{{ route('dashboard.index') }}" class="text-sm text-gray-400 hover:text-gray-600 hover:underline">{{ __('app.dashboard.backToDashboard') }}</a>
</div>
@endsection
