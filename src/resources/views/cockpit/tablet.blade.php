@extends('layouts.cockpit')
@section('title', 'Tablet Cockpit')

@section('content')
<div class="h-full flex flex-col" x-data="cockpit()">

    {{-- ── ON AIR: Top Status Bar ──────────────────────────────────────────── --}}
    <template x-if="activeSession">
        <div class="bg-green-900 text-white px-6 py-3 flex items-center justify-between flex-shrink-0">
            <div class="flex items-center gap-3">
                <span class="relative flex h-3 w-3">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                    <span class="relative inline-flex h-3 w-3 rounded-full bg-red-500"></span>
                </span>
                <span class="font-mono font-bold text-base" x-text="activeSession.event.callsign"></span>
                <span class="text-xs bg-white/20 px-3 py-1 rounded-lg font-bold"
                      x-text="activeSession.band.toUpperCase() + ' · ' + activeSession.mode"></span>
                <span class="text-xs opacity-70">On Air</span>
                <span class="font-mono text-xs tabular-nums opacity-80" x-text="elapsed"></span>
            </div>
            <div class="flex items-center gap-4">
                <span class="bg-blue-500/30 text-white text-xs font-bold px-3 py-1 rounded-full"
                      x-text="sessionQsoCount + ' QSO' + (sessionQsoCount !== 1 ? 's' : '')"></span>
                <form method="POST" action="{{ route('dashboard.session.end') }}">
                    @csrf
                    <input type="hidden" name="event_id" :value="activeSession.event_id">
                    <input type="hidden" name="session_id" :value="activeSession.id">
                    <button type="submit"
                            class="bg-red-600 text-white px-4 py-2 rounded-lg text-xs font-black uppercase active:scale-95 transition"
                            onclick="return confirm('{{ addslashes(__('app.session.qrtConfirm')) }}')">
                        QRT
                    </button>
                </form>
            </div>
        </div>
    </template>

    {{-- ── OFF AIR: Status Banner ──────────────────────────────────────────── --}}
    <template x-if="!activeSession && !showBandMode">
        <div class="bg-gray-200 text-gray-600 px-6 py-3 text-center flex-shrink-0">
            <p class="text-xs font-black uppercase tracking-widest">{{ __('app.session.offAir') }}</p>
        </div>
    </template>

    {{-- ── Main Content: Two-Column when ON AIR ────────────────────────────── --}}
    <div class="flex-1 overflow-hidden">

        {{-- ── ON AIR: Split layout ────────────────────────────────────────── --}}
        <template x-if="activeSession">
            <div class="h-full grid grid-cols-5 divide-x divide-gray-200">

                {{-- Left Column (3/5): QSO Form --}}
                <div class="col-span-3 overflow-y-auto p-6 space-y-5">

                    {{-- Error message --}}
                    <div x-show="qsoError" x-cloak
                         class="bg-red-50 border border-red-200 text-red-700 text-xs rounded-lg px-3 py-2">
                        <span x-text="qsoError"></span>
                    </div>

                    {{-- Flash confirmation --}}
                    <div x-show="qsoFlash" x-cloak
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 scale-95"
                         x-transition:enter-end="opacity-100 scale-100"
                         x-transition:leave="transition ease-in duration-150"
                         x-transition:leave-start="opacity-100"
                         x-transition:leave-end="opacity-0"
                         class="bg-green-100 border border-green-300 text-green-800 text-sm font-bold rounded-lg px-4 py-3 text-center">
                        QSO Logged!
                    </div>

                    <p class="text-[10px] font-black uppercase tracking-widest text-gray-400">{{ __('app.cockpit.newContact') }}</p>

                    {{-- Callsign input --}}
                    <div>
                        <input type="text" id="cockpit-call-input"
                               x-model="qso.call"
                               @input="qso.call = qso.call.toUpperCase(); fetchOperatorName()"
                               inputmode="text"
                               autocomplete="off"
                               autocorrect="off"
                               autocapitalize="characters"
                               spellcheck="false"
                               placeholder="{{ __('app.cockpit.callsignPlaceholder') }}"
                               class="w-full text-4xl font-mono font-bold text-center border-2 border-gray-200 rounded-2xl py-5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 placeholder-gray-300">
                    </div>
                    
                    {{-- Operator name (read-only display) --}}
                    <div class="w-full text-sm font-semibold text-center border-2 border-gray-100 bg-gray-50 rounded-2xl py-3 min-h-[3rem] flex items-center justify-center select-none">
                        <span x-show="operatorName" x-text="operatorName" class="text-gray-700"></span>
                        <span x-show="!operatorName" class="text-gray-300">{{ __('app.cockpit.operatorNamePlaceholder') }}</span>
                    </div>
                    
                    {{-- Callsign suggestions --}}
                    <div x-show="suggestions.length > 0" x-cloak class="mt-2">
                        <div class="bg-white border border-gray-200 rounded-lg shadow-lg overflow-hidden">
                            <template x-for="suggestion in suggestions" :key="suggestion.callsign">
                                <div @click="selectSuggestion(suggestion.callsign)"
                                     class="px-4 py-2 border-b border-gray-100 cursor-pointer hover:bg-gray-50 text-sm font-mono"
                                     x-text="suggestion.callsign"></div>
                            </template>
                        </div>
                    </div>

                    {{-- RST fields --}}
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1" x-text="rstLabel + ' Sent'"></label>
                            <input type="text" x-model="qso.rst_sent" inputmode="numeric"
                                   :placeholder="rstPlaceholder"
                                   class="w-full border-gray-200 rounded-xl text-center font-bold text-xl py-3">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1" x-text="rstLabel + ' Rcvd'"></label>
                            <input type="text" x-model="qso.rst_rcvd" inputmode="numeric"
                                   :placeholder="rstPlaceholder"
                                   class="w-full border-gray-200 rounded-xl text-center font-bold text-xl py-3">
                        </div>
                     </div>

                     {{-- Gridsquare input (optional, auto-filled from GPS) --}}
                     <div>
                         <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1">{{ __('app.session.gridsquare') }}</label>
                         <input type="text" x-model="qso.gridsquare" maxlength="6"
                                inputmode="text"
                                :placeholder="gridsquarePlaceholder"
                                class="w-full border-gray-200 rounded-xl text-center font-mono text-lg py-2">
                     </div>

                     {{-- LOG button --}}
                    <button @click="saveQso()"
                            :disabled="qsoSaving || !qso.call.trim()"
                            class="w-full py-6 bg-blue-700 text-white text-xl font-black rounded-2xl shadow-lg active:scale-95 disabled:opacity-40 transition flex items-center justify-center gap-2">
                        <span x-show="!qsoSaving">LOG QSO</span>
                        <span x-show="qsoSaving" class="animate-spin h-5 w-5 border-2 border-white border-t-transparent rounded-full"></span>
                    </button>
                </div>

                {{-- Right Column (2/5): Session Info + QSO History --}}
                <div class="col-span-2 overflow-y-auto bg-gray-50 flex flex-col">

                    {{-- Session Info Card --}}
                    <div class="p-5 border-b border-gray-200 bg-white">
                        <p class="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-3">Session</p>
                        <div class="grid grid-cols-3 gap-2">
                            <div class="bg-gray-50 rounded-lg p-2 text-center">
                                <p class="text-[9px] uppercase font-bold text-gray-400">Event</p>
                                <p class="font-mono font-bold text-xs" x-text="activeSession.event.callsign"></p>
                            </div>
                            <div class="bg-gray-50 rounded-lg p-2 text-center">
                                <p class="text-[9px] uppercase font-bold text-gray-400">Band</p>
                                <p class="font-mono font-bold text-xs" x-text="activeSession.band.toUpperCase()"></p>
                            </div>
                            <div class="bg-gray-50 rounded-lg p-2 text-center">
                                <p class="text-[9px] uppercase font-bold text-gray-400">Mode</p>
                                <p class="font-mono font-bold text-xs" x-text="activeSession.mode"></p>
                            </div>
                        </div>
                    </div>

                    {{-- QSO History --}}
                    <div class="flex-1 overflow-y-auto p-5">
                        <p class="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-3">
                            {{ __('app.cockpit.recentQsos') }}
                            <span class="text-gray-300 ml-1" x-text="'(' + recentQsos.length + ')'"></span>
                        </p>

                        <div class="space-y-1" x-show="recentQsos.length > 0">
                            <template x-for="r in recentQsos" :key="r.id">
                                <div class="bg-white border border-gray-100 px-3 py-2 rounded-lg">
                                    {{-- Display row --}}
                                    <div x-show="editingQsoId !== r.id" @click="startEdit(r)" class="flex items-center justify-between cursor-pointer">
                                        <span class="font-mono font-bold text-sm" x-text="r.call"></span>
                                        <div class="flex items-center gap-3">
                                            <span class="text-[10px] text-gray-400" x-text="r.rst_sent + '/' + r.rst_rcvd"></span>
                                            <span class="text-[10px] font-mono text-gray-400" x-text="r.time"></span>
                                        </div>
                                    </div>
                                    {{-- Edit row --}}
                                    <div x-show="editingQsoId === r.id" x-cloak class="space-y-2">
                                        <div class="flex gap-2">
                                            <input type="text" x-model="editForm.call" @input="editForm.call = editForm.call.toUpperCase()"
                                                   class="flex-1 font-mono font-bold text-sm border-gray-200 rounded-lg px-2 py-1 focus:ring-blue-500 focus:border-blue-500">
                                            <input type="text" x-model="editForm.rst_sent" :placeholder="rstPlaceholder"
                                                   class="w-16 text-center text-xs border-gray-200 rounded-lg px-2 py-1">
                                            <input type="text" x-model="editForm.rst_rcvd" :placeholder="rstPlaceholder"
                                                   class="w-16 text-center text-xs border-gray-200 rounded-lg px-2 py-1">
                                        </div>
                                        <div class="flex gap-2">
                                            <button @click="saveEdit()" :disabled="editSaving"
                                                    class="flex-1 text-[10px] font-bold text-white bg-blue-600 rounded-lg py-1.5 disabled:opacity-50">Save</button>
                                            <button @click="cancelEdit()"
                                                    class="flex-1 text-[10px] font-bold text-gray-500 bg-gray-100 rounded-lg py-1.5">Cancel</button>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div x-show="recentQsos.length === 0" class="text-center py-8 text-gray-400">
                            <p class="text-xs">{{ __('app.cockpit.noQsosYet') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        {{-- ── OFF AIR: Event Selection ────────────────────────────────────── --}}
        <template x-if="!activeSession && !showBandMode">
            <div class="h-full flex items-start justify-center overflow-y-auto p-8">
                <div class="w-full max-w-lg space-y-4">
                    <p class="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-2">{{ __('app.cockpit.selectEvent') }}</p>

                    <template x-for="(ev, idx) in events" :key="ev.id">
                        <button x-show="ev.status === 'running'"
                                @click="selectEvent(idx)"
                                class="w-full flex items-center justify-between p-5 bg-white border-2 border-gray-200 rounded-2xl active:border-blue-500 active:scale-[0.98] transition">
                            <div class="flex items-center gap-3">
                                <template x-if="ev.isOnAir">
                                    <span class="relative flex h-3 w-3 flex-shrink-0">
                                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                                        <span class="relative inline-flex h-3 w-3 rounded-full bg-red-500"></span>
                                    </span>
                                </template>
                                <template x-if="!ev.isOnAir">
                                    <span class="h-3 w-3 rounded-full bg-green-500 flex-shrink-0"></span>
                                </template>
                                <div class="text-left">
                                    <p class="font-mono font-bold text-lg text-blue-700" x-text="ev.callsign"></p>
                                    <p class="text-xs text-gray-400" x-text="ev.name"></p>
                                </div>
                            </div>
                            <span class="text-xs font-black uppercase text-blue-600">{{ __('app.session.goOnAir') }}</span>
                        </button>
                    </template>

                    <template x-if="events.filter(e => e.status === 'running').length === 0">
                        <div class="text-center py-16 text-gray-400">
                            <svg class="w-16 h-16 mx-auto mb-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <p class="text-base font-medium">{{ __('app.cockpit.noEvents') }}</p>
                        </div>
                    </template>
                </div>
            </div>
        </template>

        {{-- ── Band / Mode Selection ───────────────────────────────────────── --}}
        <template x-if="!activeSession && showBandMode">
            <div class="h-full flex items-start justify-center overflow-y-auto p-8">
                <div class="w-full max-w-lg space-y-5">
                    {{-- Back button --}}
                    <button @click="cancelSelect()" class="flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                        {{ __('app.cockpit.back') }}
                    </button>

                    {{-- Event header --}}
                    <div class="text-center">
                        <p class="font-mono font-bold text-2xl text-blue-700" x-text="selectedEvent.callsign"></p>
                        <p class="text-sm text-gray-400 mt-1" x-text="selectedEvent.name"></p>
                    </div>

                    <form method="POST" action="{{ route('dashboard.session.start') }}">
                        @csrf
                        <input type="hidden" name="event_id" :value="selectedEvent ? selectedEvent.id : ''">

                        <div class="space-y-5">
                            {{-- Band --}}
                            <div>
                                <label class="block text-[10px] font-black text-gray-400 uppercase mb-2">{{ __('app.session.band') }}</label>
                                <div class="grid grid-cols-6 gap-2">
                                    <template x-for="b in availableBands" :key="b">
                                        <label class="cursor-pointer">
                                            <input type="radio" name="band" :value="b" class="sr-only peer" required
                                                   @change="onBandChange(b)">
                                            <span class="block text-center px-1 py-3 rounded-xl border-2 border-gray-200 text-sm font-mono font-bold text-gray-600
                                                         peer-checked:bg-blue-600 peer-checked:text-white peer-checked:border-blue-600
                                                         active:scale-95 transition"
                                                  x-text="b">
                                            </span>
                                        </label>
                                    </template>
                                </div>
                            </div>

                            {{-- Mode --}}
                            <div x-show="selectedBand" x-cloak>
                                <label class="block text-[10px] font-black text-gray-400 uppercase mb-2">{{ __('app.session.mode') }}</label>
                                <div class="grid grid-cols-6 gap-2">
                                    <template x-for="m in availableModes" :key="m">
                                        <label class="cursor-pointer">
                                            <input type="radio" name="mode" :value="m" class="sr-only peer" required>
                                            <span class="block text-center px-1 py-3 rounded-xl border-2 border-gray-200 text-sm font-bold text-gray-600
                                                         peer-checked:bg-blue-600 peer-checked:text-white peer-checked:border-blue-600
                                                         active:scale-95 transition"
                                                  x-text="m">
                                            </span>
                                        </label>
                                    </template>
                                </div>
                            </div>

                            {{-- GO ON AIR --}}
                            <button type="submit"
                                    class="w-full py-5 bg-green-600 text-white text-xl font-black rounded-2xl shadow-lg active:scale-95 transition flex items-center justify-center gap-2 mt-4">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <polygon points="5 3 19 12 5 21 5 3" fill="currentColor"/>
                                </svg>
                                {{ __('app.session.goOnAir') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </template>

    </div>

    {{-- ── Footer: switch link ─────────────────────────────────────────────── --}}
    <div class="flex-shrink-0 border-t border-gray-100 py-2 text-center bg-white">
        <a href="{{ route('dashboard.index') }}?device=desktop" class="text-[10px] text-gray-400 hover:text-gray-600">
            {{ __('app.cockpit.fullDashboard') }}
        </a>
    </div>

</div>
@endsection

@push('scripts')
@include('cockpit._alpine')
@endpush
