@extends('layouts.app')
@section('title', 'HF Propagation — ' . config('club.callsign'))

@php
use Carbon\Carbon;

// Solar index labelling helpers
$sfiMeta = match(true) {
    $solar['sfi'] >= 160 => ['label' => 'Excellent', 'class' => 'bg-blue-100 text-blue-800'],
    $solar['sfi'] >= 130 => ['label' => 'Good',      'class' => 'bg-green-100 text-green-800'],
    $solar['sfi'] >= 100 => ['label' => 'Moderate',  'class' => 'bg-yellow-100 text-yellow-800'],
    $solar['sfi'] >= 80  => ['label' => 'Low',       'class' => 'bg-orange-100 text-orange-700'],
    default              => ['label' => 'Very Low',   'class' => 'bg-red-100 text-red-700'],
};

$kMeta = match(true) {
    $solar['kindex'] >= 5 => ['label' => 'Storm',     'class' => 'bg-red-100 text-red-700'],
    $solar['kindex'] >= 4 => ['label' => 'Active',    'class' => 'bg-orange-100 text-orange-700'],
    $solar['kindex'] >= 3 => ['label' => 'Unsettled', 'class' => 'bg-yellow-100 text-yellow-800'],
    $solar['kindex'] >= 2 => ['label' => 'Quiet',     'class' => 'bg-green-100 text-green-800'],
    default               => ['label' => 'Very Quiet','class' => 'bg-blue-100 text-blue-800'],
};

$aMeta = match(true) {
    $solar['aindex'] >= 50 => ['label' => 'Severe',    'class' => 'bg-red-100 text-red-700'],
    $solar['aindex'] >= 30 => ['label' => 'Active',    'class' => 'bg-orange-100 text-orange-700'],
    $solar['aindex'] >= 20 => ['label' => 'Unsettled', 'class' => 'bg-yellow-100 text-yellow-800'],
    $solar['aindex'] >= 8  => ['label' => 'Quiet',     'class' => 'bg-green-100 text-green-800'],
    default                => ['label' => 'Very Quiet','class' => 'bg-blue-100 text-blue-800'],
};

$continentNames = \App\Services\PropagationMatrixService::CONTINENTS;
@endphp

@section('content')
<div class="max-w-7xl mx-auto px-3 sm:px-4 py-6 space-y-5">

    {{-- ── Page header ────────────────────────────────────────────────────── --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">HF Propagation Dashboard</h1>
            <p class="text-xs text-gray-400 mt-0.5">
                From {{ config('club.gridsquare') }} ({{ config('club.callsign') }})
                &middot;
                @if($solar['error'])
                    <span class="text-red-500">Solar data unavailable</span>
                @else
                    Updated {{ $solar['updated'] }}
                @endif
            </p>
        </div>
        <div class="flex items-center gap-3">
            <span class="inline-flex items-center gap-1.5 text-xs text-gray-500">
                @if($isDay)
                    <svg class="w-4 h-4 text-yellow-500" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2a1 1 0 011 1v1a1 1 0 11-2 0V3a1 1 0 011-1zm0 15a5 5 0 100-10 5 5 0 000 10zm7.07-12.07a1 1 0 010 1.41l-.71.71a1 1 0 11-1.41-1.41l.71-.71a1 1 0 011.41 0zM21 11h1a1 1 0 110 2h-1a1 1 0 110-2zM4.93 4.93a1 1 0 011.41 0l.71.71A1 1 0 115.64 7.05l-.71-.71a1 1 0 010-1.41zM3 11H2a1 1 0 100 2h1a1 1 0 100-2zm1.93 6.07l.71-.71A1 1 0 117.05 17.77l-.71.71a1 1 0 11-1.41-1.41zM12 20a1 1 0 011 1v1a1 1 0 11-2 0v-1a1 1 0 011-1zm6.36-2.64a1 1 0 010-1.41l.71-.71a1 1 0 111.41 1.41l-.71.71a1 1 0 01-1.41 0z"/></svg>
                    Daytime conditions
                @else
                    <svg class="w-4 h-4 text-indigo-400" fill="currentColor" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"/></svg>
                    Nighttime conditions
                @endif
            </span>
            <button onclick="window.location.reload()"
                    class="text-xs text-gray-500 hover:text-gray-700 border border-gray-200 rounded-lg px-3 py-1.5 hover:bg-gray-50 transition">
                ↺ Refresh
            </button>
        </div>
    </div>

    {{-- ── Solar indices ───────────────────────────────────────────────────── --}}
    <div class="grid grid-cols-3 sm:grid-cols-6 gap-2 sm:gap-3">
        @foreach([
            ['SFI',        $solar['sfi'],        $sfiMeta,                        'Solar Flux Index'],
            ['K-Index',    $solar['kindex'],      $kMeta,                          'Geomagnetic activity (0–9)'],
            ['A-Index',    $solar['aindex'],      $aMeta,                          'Daily geomagnetic index'],
            ['Sunspots',   $solar['sunspots'],    ['label'=>'','class'=>''],        'Sunspot number'],
            ['X-Ray',      $solar['xray'],        ['label'=>'','class'=>''],        'Solar X-ray flux'],
            ['Solar Wind', round($solar['solar_wind']).' km/s', ['label'=>'','class'=>''], 'Solar wind speed'],
        ] as [$title, $value, $meta, $tooltip])
        <div class="bg-white rounded-xl border border-gray-200 p-3 text-center" title="{{ $tooltip }}">
            <div class="text-[10px] font-semibold uppercase tracking-wide text-gray-400">{{ $title }}</div>
            <div class="text-xl sm:text-2xl font-bold text-gray-800 mt-0.5">{{ $value }}</div>
            @if($meta['label'])
            <span class="inline-block mt-1 text-[10px] font-semibold px-1.5 py-0.5 rounded-full {{ $meta['class'] }}">
                {{ $meta['label'] }}
            </span>
            @endif
        </div>
        @endforeach
    </div>

    {{-- ── Matrix + Chat ──────────────────────────────────────────────────── --}}
    <div class="grid grid-cols-1 lg:grid-cols-5 gap-4 sm:gap-5">

        {{-- Band × Continent matrix --}}
        <div class="lg:col-span-3 bg-white rounded-xl border border-gray-200 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-100">
                <h2 class="font-semibold text-gray-900 text-sm">Band Conditions</h2>
                <p class="text-xs text-gray-400">Estimated conditions from {{ config('club.gridsquare') }} per continent</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100">
                            <th class="text-left px-4 py-2 font-semibold text-gray-500 w-16">Band</th>
                            @foreach($continentNames as $code => $name)
                            <th class="text-center px-1 py-2 font-semibold text-gray-500" title="{{ $name }}">{{ $code }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($matrix as $band => $continents)
                        <tr class="border-t border-gray-50 hover:bg-gray-50/50 transition">
                            <td class="px-4 py-2.5 font-mono font-bold text-gray-700">{{ $band }}</td>
                            @foreach($continents as $continent => $data)
                            <td class="text-center px-1 py-2">
                                <span class="inline-flex items-center justify-center w-[5.5rem] py-0.5 rounded-full text-[10px] font-semibold {{ $data['class'] }}">
                                    {{ $data['label'] }}
                                </span>
                            </td>
                            @endforeach
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Legend --}}
            <div class="px-4 py-2.5 border-t border-gray-100 flex flex-wrap gap-x-4 gap-y-1">
                @foreach([
                    ['Excellent', 'bg-blue-100 text-blue-800'],
                    ['Good',      'bg-green-100 text-green-800'],
                    ['Fair',      'bg-yellow-100 text-yellow-800'],
                    ['Poor',      'bg-orange-100 text-orange-700'],
                    ['Closed',    'bg-gray-100 text-gray-400'],
                ] as [$lbl, $cls])
                <span class="inline-flex items-center gap-1 text-[10px] text-gray-500">
                    <span class="inline-block px-1.5 py-px rounded-full text-[9px] font-semibold {{ $cls }}">{{ $lbl }}</span>
                </span>
                @endforeach
                <span class="text-[10px] text-gray-400 ml-auto">Based on HamQSL + path model · not VOACAP</span>
            </div>
        </div>

        {{-- AI chat widget --}}
        <div class="lg:col-span-2 flex flex-col bg-white rounded-xl border border-gray-200 overflow-hidden"
             x-data="propagationChat()" x-init="init()">

            <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
                <div>
                    <h2 class="font-semibold text-gray-900 text-sm">Ask the Elmer</h2>
                    <p class="text-[10px] text-gray-400">{{ app(\App\Services\AiChatService::class)->model() }} · propagation advisor</p>
                </div>
                <div class="flex items-center gap-2">
                    <button @click="clearChat()" title="Clear chat" class="text-[10px] text-gray-400 hover:text-gray-600 transition">✕ clear</button>
                    <span class="relative flex h-2 w-2">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                        <span class="relative inline-flex h-2 w-2 rounded-full bg-green-500"></span>
                    </span>
                </div>
            </div>

            {{-- Messages --}}
            <div class="flex-1 overflow-y-auto p-3 space-y-2.5 min-h-[260px] max-h-[420px]" x-ref="messages">
                <template x-if="messages.length === 0">
                    <div class="text-center text-gray-400 text-xs py-6 space-y-3">
                        <p class="text-sm">Ask me anything about current propagation.</p>
                        <div class="flex flex-wrap gap-2 justify-center">
                            @foreach([
                                'Best band for DX right now?',
                                'Is 10m open to Japan?',
                                'Should I use FT8 or CW?',
                                'What to expect tonight?',
                            ] as $suggestion)
                            <button @click="sendSuggestion('{{ $suggestion }}')"
                                    class="text-[11px] bg-gray-50 border border-gray-200 rounded-full px-3 py-1 hover:bg-blue-50 hover:border-blue-200 hover:text-blue-700 transition">
                                {{ $suggestion }}
                            </button>
                            @endforeach
                        </div>
                    </div>
                </template>

                <template x-for="(msg, i) in messages" :key="i">
                    <div :class="msg.role === 'user' ? 'flex justify-end' : 'flex justify-start'">
                        <div class="max-w-[88%] rounded-xl px-3 py-2 text-xs leading-relaxed"
                             :class="msg.role === 'user'
                                 ? 'bg-blue-600 text-white rounded-br-sm'
                                 : 'bg-gray-100 text-gray-800 rounded-bl-sm'"
                             x-text="msg.content">
                        </div>
                    </div>
                </template>

                <template x-if="loading">
                    <div class="flex justify-start">
                        <div class="bg-gray-100 rounded-xl rounded-bl-sm px-3 py-2.5">
                            <span class="flex gap-1 items-center">
                                <span class="w-1.5 h-1.5 bg-gray-400 rounded-full animate-bounce" style="animation-delay:0ms"></span>
                                <span class="w-1.5 h-1.5 bg-gray-400 rounded-full animate-bounce" style="animation-delay:150ms"></span>
                                <span class="w-1.5 h-1.5 bg-gray-400 rounded-full animate-bounce" style="animation-delay:300ms"></span>
                            </span>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Input --}}
            <div class="p-3 border-t border-gray-100">
                <form @submit.prevent="send()" class="flex gap-2">
                    <input x-model="input"
                           type="text"
                           maxlength="{{ \App\Http\Controllers\Dashboard\PropagationController::MAX_MESSAGE_LENGTH }}"
                           placeholder="Ask about propagation…"
                           :disabled="loading"
                           class="flex-1 text-xs border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:opacity-50">
                    <button type="submit"
                            :disabled="loading || input.trim() === ''"
                            class="bg-blue-600 hover:bg-blue-700 disabled:opacity-40 text-white px-3 py-2 rounded-lg text-xs font-semibold transition-all active:scale-95">
                        Send
                    </button>
                </form>
            </div>
        </div>
    </div>

    {{-- ── VHF conditions (if any are active) ────────────────────────────── --}}
    @if(!empty($solar['vhf']))
    <div class="bg-white rounded-xl border border-gray-200 p-4">
        <h2 class="font-semibold text-gray-900 text-sm mb-3">VHF / 6m Conditions</h2>
        <div class="flex flex-wrap gap-2">
            @foreach($solar['vhf'] as $phenomenon => $status)
            <span class="inline-flex items-center gap-1.5 text-xs px-3 py-1 rounded-full border
                {{ $status === 'Band Closed' ? 'bg-gray-50 border-gray-200 text-gray-400' : 'bg-green-50 border-green-200 text-green-700 font-semibold' }}">
                @if($status !== 'Band Closed')
                <span class="w-1.5 h-1.5 rounded-full bg-green-500 animate-pulse"></span>
                @endif
                {{ $phenomenon }}: {{ $status }}
            </span>
            @endforeach
        </div>
    </div>
    @endif

</div>
@endsection

@push('scripts')
<script>
function propagationChat() {
    return {
        messages: [],
        input: '',
        loading: false,

        init() {
            // Restore session messages from sessionStorage
            const saved = sessionStorage.getItem('prop_chat');
            if (saved) {
                try { this.messages = JSON.parse(saved); } catch {}
            }
        },

        async send() {
            const text = this.input.trim();
            if (!text || this.loading) return;

            this.input = '';
            this.messages.push({ role: 'user', content: text });
            this.loading = true;
            this.$nextTick(() => this.scrollToBottom());

            try {
                const res = await fetch('{{ route('dashboard.propagation.chat') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({
                        message: text,
                        history: this.messages.slice(0, -1).slice(-10),
                    }),
                });

                const body = await res.text();

                let data;
                try {
                    data = JSON.parse(body);
                } catch (parseErr) {
                    console.error('Propagation chat — non-JSON response (HTTP ' + res.status + '):', body.slice(0, 300));
                    this.messages.push({ role: 'assistant', content: '⚠ Server error (HTTP ' + res.status + '). Check console.' });
                    return;
                }

                if (data.reply) {
                    this.messages.push({ role: 'assistant', content: data.reply });
                } else if (data.error) {
                    this.messages.push({ role: 'assistant', content: '⚠ ' + data.error });
                } else {
                    console.warn('Propagation chat — unexpected response:', data);
                    this.messages.push({ role: 'assistant', content: '⚠ Empty response from AI.' });
                }
            } catch (networkErr) {
                console.error('Propagation chat — network error:', networkErr);
                this.messages.push({ role: 'assistant', content: '⚠ Network error: ' + networkErr.message });
            } finally {
                this.loading = false;
                this.$nextTick(() => this.scrollToBottom());
                sessionStorage.setItem('prop_chat', JSON.stringify(this.messages.slice(-20)));
            }
        },

        clearChat() {
            this.messages = [];
            sessionStorage.removeItem('prop_chat');
        },

        sendSuggestion(text) {
            this.input = text;
            this.send();
        },

        scrollToBottom() {
            this.$refs.messages.scrollTop = this.$refs.messages.scrollHeight;
        },
    };
}
</script>
@endpush
