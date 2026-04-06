@extends('layouts.app')
@section('title', __('app.upload.title'))

@push('styles')
<script src="https://unpkg.com/htmx.org@1.9.12" defer></script>
@endpush

@section('content')
<div class="max-w-2xl mx-auto px-4 py-10 space-y-6">

    <div>
        <h1 class="text-2xl font-bold text-gray-900">{{ __('app.upload.title') }}</h1>
        <p class="text-sm text-gray-500 mt-1">{{ __('app.upload.subtitle') }}</p>
    </div>

    @if($events->isEmpty())
        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 text-sm text-yellow-800">
            {{ __('app.upload.notAuthorized') }}
        </div>
    @else

    {{-- Upload form --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-6 py-4 border-b border-gray-100">
            <h2 class="text-base font-semibold text-gray-900">{{ __('app.upload.title') }}</h2>
        </div>
        <div class="px-6 py-5">
            <form id="upload-form"
                  hx-post="{{ route('dashboard.upload.store') }}"
                  hx-target="#upload-result"
                  hx-swap="innerHTML"
                  hx-encoding="multipart/form-data"
                  hx-indicator="#upload-spinner"
                  class="space-y-5">
                @csrf

                {{-- Event selector --}}
                <div>
                    <label for="event_id" class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.upload.selectEvent') }}</label>
                    <select id="event_id" name="event_id" required
                            class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm
                                   focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        @foreach($events as $event)
                            <option value="{{ $event->id }}">
                                {{ $event->callsign }}
                                @if($event->name) — {{ $event->name }} @endif
                                ({{ $event->start_date->format('Y') }})
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- File picker --}}
                <div>
                    <label for="file" class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.upload.selectFile') }}</label>
                    <input id="file" name="file" type="file" accept=".adi,.adif" required
                           class="w-full text-sm text-gray-600 file:mr-4 file:py-2 file:px-4
                                  file:rounded-md file:border-0 file:text-sm file:font-medium
                                  file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100
                                  cursor-pointer">
                    <p class="mt-1 text-xs text-gray-400">{{ __('app.upload.fileLimits') }}</p>
                </div>

                {{-- Admin options --}}
                @if(auth()->user()->isAdmin())
                    <div class="pt-1 border-t border-gray-100">
                        <p class="text-xs font-medium text-gray-500 mb-2">{{ __('app.upload.adminOptions') }}</p>
                        <label class="flex items-center gap-2 text-sm text-gray-600">
                            <input type="checkbox" name="force_set_operator" value="1"
                                   class="rounded border-gray-300">
                            {{ __('app.upload.forceOperator') }}
                        </label>
                    </div>
                @endif

                <button type="submit"
                        class="relative inline-flex items-center justify-center px-5 py-2.5 bg-blue-700 hover:bg-blue-800
                               text-white rounded-md text-sm font-semibold transition">
                    <span id="upload-spinner" class="htmx-indicator absolute left-3">
                        <svg class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                        </svg>
                    </span>
                    {{ __('app.upload.uploadBtn') }}
                </button>
            </form>
        </div>
    </div>

    {{-- Upload result injected here --}}
    <div id="upload-result"></div>

    @endif

    <a href="{{ route('dashboard.index') }}" class="text-sm text-gray-400 hover:text-gray-600 hover:underline">
        {{ __('app.upload.backToDashboard') }}
    </a>

</div>
@endsection

@push('scripts')
<script>
const _t = {
    uploadFailed: '{{ __('app.upload.uploadFailed') ?? 'Upload failed' }}',
    filteredOut:  '{{ __('app.upload.filteredOut', [':count' => '']) }}',
    duplicates:   '{{ __('app.upload.duplicates', [':count' => '']) }}',
    byMode:       '{{ __('app.upload.byMode') }}',
    byBand:       '{{ __('app.upload.byBand') }}',
    successPrefix:'{{ __('app.upload.successPrefix') }}',
};

document.body.addEventListener('htmx:beforeSwap', function (e) {
    if (e.detail.target.id !== 'upload-result') return;

    try {
        const data = JSON.parse(e.detail.xhr.responseText);
        e.detail.shouldSwap = true;
        e.detail.serverResponse = renderUploadResult(data, e.detail.xhr.status);
    } catch (_) {}
});

function renderUploadResult(data, status) {
    if (data.error) {
        return `<div class="bg-red-50 border border-red-200 rounded-lg p-4 text-sm text-red-700">
            <strong>{{ __('app.upload.title') }}:</strong> ${data.error}
        </div>`;
    }

    const warn = data.filtered_out > 0
        ? `<p class="text-sm text-yellow-700 mt-1">${data.filtered_out} {{ __('app.upload.filteredOut', [':count' => '']) }}</p>`
        : '';

    const dupes = data.duplicates > 0
        ? `<p class="text-sm text-gray-500 mt-1">${data.duplicates} {{ __('app.upload.duplicates', [':count' => '']) }}</p>`
        : '';

    let modeHtml = '';
    if (data.stats && data.stats.byMode) {
        const pills = Object.entries(data.stats.byMode)
            .map(([m, c]) => `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs bg-gray-100 text-gray-600">${m}: ${c}</span>`)
            .join(' ');
        modeHtml = `<div><p class="text-sm font-medium text-gray-700 mb-1.5">{{ __('app.upload.byMode') }}</p><div class="flex flex-wrap gap-2">${pills}</div></div>`;
    }

    let bandHtml = '';
    if (data.stats && data.stats.byBand) {
        const pills = Object.entries(data.stats.byBand)
            .map(([b, c]) => `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs border border-gray-200 text-gray-600">${b}: ${c}</span>`)
            .join(' ');
        bandHtml = `<div><p class="text-sm font-medium text-gray-700 mb-1.5">{{ __('app.upload.byBand') }}</p><div class="flex flex-wrap gap-2">${pills}</div></div>`;
    }

    return `<div class="bg-green-50 border border-green-200 rounded-lg p-5 space-y-4">
        <div>
            <p class="text-green-800 font-semibold">
                ✓ ${data.imported} {{ __('app.upload.successPrefix') }} ${data.operator_callsign}
            </p>
            ${warn}${dupes}
        </div>
        ${modeHtml}
        ${bandHtml}
        ${data.stats?.uniqueEntities > 0 ? `<p class="text-sm text-gray-500">${data.stats.uniqueEntities} unique DXCC entit${data.stats.uniqueEntities === 1 ? 'y' : 'ies'}</p>` : ''}
    </div>`;
}
</script>
@endpush
