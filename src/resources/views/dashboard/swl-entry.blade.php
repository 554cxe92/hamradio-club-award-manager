@extends('layouts.app')

@section('title', __('app.swlEntry.title'))

@section('content')
<div class="max-w-full mx-auto px-4 sm:px-6 py-8" x-data="swlEntryApp()">

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900">{{ __('app.swlEntry.title') }}</h1>
        <p class="text-sm text-gray-500 mt-1">{{ __('app.swlEntry.description') }}</p>
    </div>

    {{-- Event selector --}}
    <div class="bg-white border border-gray-200 rounded-lg p-4 mb-4 flex flex-wrap items-end gap-4">
        <div>
            <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.swlEntry.eventLabel') }}</label>
            <select x-model="eventId" class="border border-gray-300 rounded px-2 py-2 text-sm w-56">
                <option value="">{{ __('app.swlEntry.eventAll') }}</option>
                @foreach($events as $ev)
                    <option value="{{ $ev->id }}">{{ $ev->callsign }} — {{ $ev->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="self-end flex gap-2">
            <button @click="addRow()"
                    class="px-3 py-2 rounded border border-indigo-300 text-indigo-700 text-sm font-medium hover:bg-indigo-50">
                + {{ __('app.swlEntry.addRow') }}
            </button>
            <button @click="submit()" :disabled="submitting"
                    class="px-4 py-2 rounded bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700 disabled:opacity-50">
                <span x-show="!submitting">{{ __('app.swlEntry.submit') }}</span>
                <span x-show="submitting">{{ __('app.swlEntry.submitting') }}</span>
            </button>
            <button x-show="submitted" @click="resetResults()"
                    class="px-3 py-2 rounded border border-gray-300 text-gray-600 text-sm hover:bg-gray-50">
                {{ __('app.swlEntry.resetResults') }}
            </button>
        </div>
    </div>

    {{-- Summary bar --}}
    <div x-show="submitted" class="mb-3 flex flex-wrap gap-4 text-sm px-1">
        <span class="font-semibold text-green-700"><span x-text="summary.matched"></span> {{ __('app.swlEntry.summaryMatched') }}</span>
        <span class="font-semibold text-amber-700"><span x-text="summary.rejected"></span> {{ __('app.swlEntry.summaryReject') }}</span>
        <span class="font-semibold text-gray-500"><span x-text="summary.skipped"></span> {{ __('app.swlEntry.summarySkip') }}</span>
    </div>

    {{-- Entry table --}}
    <div class="bg-white border border-gray-200 rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 w-6">#</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">{{ __('app.swlEntry.theirCall') }} *</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">{{ __('app.swlEntry.band') }} *</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">{{ __('app.swlEntry.mode') }} *</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">{{ __('app.swlEntry.date') }} *</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">{{ __('app.swlEntry.time') }} *</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">{{ __('app.swlEntry.swlCall') }} *</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">{{ __('app.swlEntry.rstRcvd') }}</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">{{ __('app.swlEntry.name') }}</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">{{ __('app.swlEntry.qth') }}</th>
                    <th class="px-3 py-2 w-8"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <template x-for="(row, idx) in rows" :key="idx">
                    <tr :class="{
                        'bg-green-50':  row.status === 'matched',
                        'bg-amber-50':  row.status === 'rejected',
                        'bg-gray-50':   row.status === 'skipped',
                        'bg-red-50':    row.status === 'error',
                    }">
                        <td class="px-3 py-1.5 text-gray-400 text-xs" x-text="idx + 1"></td>

                        {{-- Their Call --}}
                        <td class="px-1.5 py-1">
                            <input x-model="row.theircall" type="text" maxlength="30"
                                   @input="row.theircall = $event.target.value.toUpperCase()"
                                   class="border border-gray-200 rounded px-2 py-1 w-28 text-sm font-mono uppercase focus:ring-1 focus:ring-indigo-400"
                                   :disabled="row.status === 'matched' || row.status === 'skipped'">
                        </td>

                        {{-- Band --}}
                        <td class="px-1.5 py-1">
                            <select x-model="row.band"
                                    class="border border-gray-200 rounded px-2 py-1 w-20 text-sm focus:ring-1 focus:ring-indigo-400"
                                    :disabled="row.status === 'matched' || row.status === 'skipped'">
                                <option value="160m">160m</option>
                                <option value="80m">80m</option>
                                <option value="60m">60m</option>
                                <option value="40m">40m</option>
                                <option value="30m">30m</option>
                                <option value="20m" selected>20m</option>
                                <option value="17m">17m</option>
                                <option value="15m">15m</option>
                                <option value="12m">12m</option>
                                <option value="10m">10m</option>
                                <option value="6m">6m</option>
                                <option value="2m">2m</option>
                                <option value="70cm">70cm</option>
                                <option value="13cm">13cm</option>
                            </select>
                        </td>

                        {{-- Mode --}}
                        <td class="px-1.5 py-1">
                            <select x-model="row.mode"
                                    class="border border-gray-200 rounded px-2 py-1 w-20 text-sm focus:ring-1 focus:ring-indigo-400"
                                    :disabled="row.status === 'matched' || row.status === 'skipped'">
                                <option value="CW">CW</option>
                                <option value="SSB" selected>SSB</option>
                                <option value="USB">USB</option>
                                <option value="LSB">LSB</option>
                                <option value="FM">FM</option>
                                <option value="AM">AM</option>
                                <option value="FT8">FT8</option>
                                <option value="FT4">FT4</option>
                                <option value="RTTY">RTTY</option>
                                <option value="PSK31">PSK31</option>
                                <option value="DIGI">DIGI</option>
                            </select>
                        </td>

                        {{-- Date --}}
                        <td class="px-1.5 py-1">
                            <input x-model="row.date" type="date"
                                   class="border border-gray-200 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-indigo-400"
                                   :disabled="row.status === 'matched' || row.status === 'skipped'">
                        </td>

                        {{-- Time --}}
                        <td class="px-1.5 py-1">
                            <input x-model="row.time" type="time"
                                   class="border border-gray-200 rounded px-2 py-1 w-24 text-sm focus:ring-1 focus:ring-indigo-400"
                                   :disabled="row.status === 'matched' || row.status === 'skipped'">
                        </td>

                        {{-- SWL Call --}}
                        <td class="px-1.5 py-1">
                            <input x-model="row.swl_call" type="text" maxlength="30"
                                   @input="row.swl_call = $event.target.value.toUpperCase()"
                                   class="border border-gray-200 rounded px-2 py-1 w-28 text-sm font-mono uppercase focus:ring-1 focus:ring-indigo-400"
                                   :disabled="row.status === 'matched' || row.status === 'skipped'">
                        </td>

                        {{-- RST --}}
                        <td class="px-1.5 py-1">
                            <input x-model="row.rst_rcvd" type="text" maxlength="10"
                                   class="border border-gray-200 rounded px-2 py-1 w-16 text-sm focus:ring-1 focus:ring-indigo-400">
                        </td>

                        {{-- Name --}}
                        <td class="px-1.5 py-1">
                            <input x-model="row.swl_name" type="text" maxlength="120"
                                   class="border border-gray-200 rounded px-2 py-1 w-32 text-sm focus:ring-1 focus:ring-indigo-400">
                        </td>

                        {{-- QTH --}}
                        <td class="px-1.5 py-1">
                            <input x-model="row.swl_qth" type="text" maxlength="120"
                                   class="border border-gray-200 rounded px-2 py-1 w-32 text-sm focus:ring-1 focus:ring-indigo-400">
                        </td>

                        {{-- Status / Remove --}}
                        <td class="px-2 py-1 text-xs whitespace-nowrap">
                            <template x-if="row.status === 'matched'">
                                <span class="text-green-700 font-semibold">✓ {{ __('app.swlEntry.statusMatched') }}</span>
                            </template>
                            <template x-if="row.status === 'rejected'">
                                <div>
                                    <span class="text-amber-700 font-semibold">⚠ {{ __('app.swlEntry.statusRejected') }}</span>
                                    <template x-if="row.near_match?.near_match_call">
                                        <div class="text-gray-500 mt-0.5">
                                            {{ __('app.swlEntry.nearMatch') }}
                                            <span class="font-mono" x-text="row.near_match.near_match_call"></span>
                                            <template x-if="row.near_match.near_match_diff != null">
                                                <span x-text="' ±' + Math.round(row.near_match.near_match_diff / 60) + 'm'"></span>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <template x-if="row.status === 'skipped'">
                                <span class="text-gray-500">{{ __('app.swlEntry.statusSkipped') }}</span>
                            </template>
                            <template x-if="row.status === 'error'">
                                <span class="text-red-600">{{ __('app.swlEntry.statusError') }}</span>
                            </template>
                            <template x-if="!row.status">
                                <button @click="removeRow(idx)"
                                        class="text-gray-400 hover:text-red-500 leading-none text-base font-bold"
                                        title="Remove row">&#x2715;</button>
                            </template>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    {{-- Bottom add-row button --}}
    <div class="mt-3">
        <button @click="addRow()"
                class="text-sm text-indigo-600 hover:text-indigo-800 font-medium">
            + {{ __('app.swlEntry.addRow') }}
        </button>
    </div>

</div>
@endsection

@push('scripts')
<script>
function swlEntryApp() {
    const today = new Date().toISOString().split('T')[0];

    function blankRow(prev) {
        return {
            theircall: '',
            band:      prev?.band  || '20m',
            mode:      prev?.mode  || 'SSB',
            date:      prev?.date  || today,
            time:      '',
            swl_call:  prev?.swl_call  || '',
            rst_rcvd:  '',
            swl_name:  prev?.swl_name  || '',
            swl_qth:   prev?.swl_qth   || '',
            status:    null,
            near_match: null,
        };
    }

    return {
        eventId:   '',
        rows:      [blankRow(null)],
        submitting: false,
        submitted:  false,
        summary:    { matched: 0, rejected: 0, skipped: 0 },

        addRow() {
            const prev = this.rows[this.rows.length - 1];
            this.rows.push(blankRow(prev));
        },

        removeRow(idx) {
            this.rows.splice(idx, 1);
            if (this.rows.length === 0) this.rows.push(blankRow(null));
        },

        resetResults() {
            this.rows.forEach(r => { r.status = null; r.near_match = null; });
            this.submitted = false;
            this.summary   = { matched: 0, rejected: 0, skipped: 0 };
        },

        async submit() {
            const validRows = this.rows.filter(r =>
                r.theircall.trim() && r.swl_call.trim() && r.date && r.time
            );
            if (validRows.length === 0) {
                alert('{{ addslashes(__('app.swlEntry.noRows')) }}');
                return;
            }

            this.submitting = true;
            try {
                const csrf = document.querySelector('meta[name=csrf-token]')?.content ?? '';
                const resp = await fetch('{{ route('dashboard.swl.entry.store') }}', {
                    method:  'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({
                        event_id: this.eventId || null,
                        rows: validRows.map(r => ({
                            theircall: r.theircall.toUpperCase().trim(),
                            band:      r.band,
                            mode:      r.mode,
                            date:      r.date,
                            time:      r.time,
                            swl_call:  r.swl_call.toUpperCase().trim(),
                            rst_rcvd:  r.rst_rcvd  || null,
                            swl_name:  r.swl_name  || null,
                            swl_qth:   r.swl_qth   || null,
                        })),
                    }),
                });

                const data = await resp.json();

                if (resp.ok) {
                    let idx = 0;
                    this.rows.forEach(r => {
                        if (r.theircall.trim() && r.swl_call.trim() && r.date && r.time) {
                            const res   = data.results[idx++];
                            r.status    = res.status;
                            r.near_match = res;
                        }
                    });
                    this.summary   = { matched: data.matched, rejected: data.rejected, skipped: data.skipped };
                    this.submitted = true;
                } else {
                    alert(data.message || 'Submission failed');
                }
            } catch (err) {
                console.error(err);
                alert('Submission failed');
            }
            this.submitting = false;
        },
    };
}
</script>
@endpush
