@extends('layouts.app')
@section('title', __('app.admin.title'))

@section('content')
<div class="max-w-7xl mx-auto px-4 py-8" x-data="adminPanel()" x-init="init()">

    {{-- Page header --}}
    <div class="mb-6 flex items-start justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('app.admin.title') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('app.admin.loggedInAs') }} <strong>{{ auth()->user()->callsign() }}</strong></p>
        </div>
        @if(!$isProd)
        <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700 border border-green-300">
            🟢 {{ __('app.admin.testMode') }}
        </span>
        @endif
    </div>

    {{-- Tab bar — hidden when an admin-only panel (users/backup/config/tools) is active --}}
    <div class="border-b border-gray-200 mb-6"
         x-show="!['users','backup','config','tools','schedule','qrz-status'].includes(activeTab)">
        <nav class="-mb-px flex space-x-6 overflow-x-auto">
            <template x-for="tab in tabs" :key="tab.id">
                <button
                    @click="activeTab = tab.id"
                    :class="activeTab === tab.id
                        ? 'border-indigo-600 text-indigo-600'
                        : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                    class="whitespace-nowrap py-3 px-1 border-b-2 font-medium text-sm transition-colors"
                    x-text="tab.label">
                </button>
            </template>
        </nav>
    </div>

    {{-- ── Events tab ────────────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'events'" x-cloak>

        {{-- New event form --}}
        <div class="bg-white border border-gray-200 rounded-lg p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">{{ __('app.admin.createEvent') }}</h2>
            <form @submit.prevent="createEvent" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.callsign') }} <span class="text-red-500">*</span></label>
                    <input x-model="newEvent.callsign" type="text" placeholder="HB9VC"
                           @input="newEvent.callsign = $event.target.value.toUpperCase()"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.slug') }} <span class="text-red-500">*</span></label>
                    <input x-model="newEvent.slug" type="text" placeholder="hb9vc-2025"
                           @input="newEventSlugTouched = true"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.nameTitle') }}</label>
                    <input x-model="newEvent.name" type="text" placeholder="HB9VC Special Event 2025"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.startUtc') }} <span class="text-red-500">*</span></label>
                    <input type="text"
                           x-init="makeFlatpickr($el)"
                           @change="newEvent.start_date = $event.target.value"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.endUtc') }} <span class="text-red-500">*</span></label>
                    <input type="text"
                           x-init="makeFlatpickr($el)"
                           @change="newEvent.end_date = $event.target.value"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div class="sm:col-span-2 flex items-center justify-between">
                    <span x-show="eventError" x-text="eventError" class="text-sm text-red-600"></span>
                    <button type="submit" :disabled="eventSaving"
                            class="ml-auto bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700 disabled:opacity-50">
                        <span x-text="eventSaving ? t.creating : t.createEventBtn"></span>
                    </button>
                </div>
            </form>
        </div>

        {{-- Events table --}}
        <div class="bg-white border border-gray-200 rounded-lg overflow-hidden">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                      <tr>
                          <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.callsign') }}</th>
                          <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.slug') }}</th>
                          <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.homeDxcc') }}</th>
                          <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.dates') }}</th>
                          <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.status') }}</th>
                          <th class="px-4 py-3 text-right font-medium text-gray-600">{{ __('app.admin.actions') }}</th>
                      </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($events as $event)
                    @php $eventLocked = $isProd && $event->start_date->lte(now()); @endphp
                    <tr x-data="eventRow({{ $event->id }}, {{ json_encode(['slug'=>$event->slug,'callsign'=>$event->callsign,'name'=>$event->name,'start_date'=>$event->start_date->format('Y-m-d\TH:i'),'end_date'=>$event->end_date->format('Y-m-d\TH:i'),'home_dxcc'=>$event->home_dxcc,'home_continent'=>$event->home_continent]) }})">
                        <td class="px-4 py-3 font-mono font-bold text-gray-900">
                            <span x-show="!editing">{{ $event->callsign }}</span>
                            <input x-show="editing" x-model="form.callsign" class="border rounded px-2 py-1 w-28 text-sm" x-cloak>
                        </td>
                        <td class="px-4 py-3 text-gray-600">
                            <span x-show="!editing">{{ $event->slug }}</span>
                            <input x-show="editing" x-model="form.slug" class="border rounded px-2 py-1 w-36 text-sm" x-cloak>
                        </td>
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">
                            {{-- View mode --}}
                            <span x-show="!editing">
                                <template x-if="form.home_dxcc">
                                    <span class="font-mono text-xs" x-text="form.home_dxcc + (form.home_continent ? ' (' + form.home_continent + ')' : '')"></span>
                                </template>
                                <template x-if="!form.home_dxcc">
                                    <span class="text-gray-300 text-xs">—</span>
                                </template>
                            </span>
                            {{-- Edit mode --}}
                            <span x-show="editing" class="flex items-center gap-1" x-cloak>
                                <input type="number" x-model.number="form.home_dxcc" min="1" max="9999"
                                       placeholder="DXCC#"
                                       class="border rounded px-2 py-1 w-20 text-sm font-mono">
                                <button type="button"
                                        @click="lookupDxccFromCallsign()"
                                        :disabled="dxccLooking"
                                        title="{{ __('app.admin.homeDxccLookup') }}"
                                        class="px-2 py-1 rounded text-xs border border-gray-300 hover:border-gray-500 hover:text-gray-700 text-gray-400 disabled:opacity-40">
                                    <span x-text="dxccLooking ? '…' : '🔍'"></span>
                                </button>
                                <span x-show="form.home_continent"
                                      class="text-xs font-semibold text-indigo-700 bg-indigo-50 border border-indigo-200 rounded px-1"
                                      x-text="form.home_continent"></span>
                            </span>
                        </td>
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">
                            <span x-show="!editing">{{ $event->start_date->format('d.m.Y H:i') }} → {{ $event->end_date->format('d.m.Y H:i') }}</span>
                            <span x-show="editing" class="flex flex-wrap gap-1 items-center" x-cloak>
                                <input type="text"
                                       @if(!$eventLocked) x-init="makeFlatpickr($el, {defaultDate: form.start_date})" @change="form.start_date = $event.target.value" @else :value="form.start_date" disabled @endif
                                       class="border rounded px-2 py-1 text-sm{{ $eventLocked ? ' bg-gray-100 text-gray-400 cursor-not-allowed' : '' }}">
                                <span class="text-gray-400">→</span>
                                <input type="text"
                                       @if(!$eventLocked) x-init="makeFlatpickr($el, {defaultDate: form.end_date})" @change="form.end_date = $event.target.value" @else :value="form.end_date" disabled @endif
                                       class="border rounded px-2 py-1 text-sm{{ $eventLocked ? ' bg-gray-100 text-gray-400 cursor-not-allowed' : '' }}">
                                @if($eventLocked)
                                <span class="text-xs text-amber-600 font-medium ml-1">🔒 {{ __('app.admin.locked') }}</span>
                                @endif
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            @if($event->isActive())
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800">{{ __('app.admin.running') }}</span>
                            @elseif($event->end_date->isPast())
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-600">{{ __('app.admin.ended') }}</span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-700">{{ __('app.admin.planned') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                {{-- Edit / Save / Cancel --}}
                                <button x-show="!editing" @click="editing = true"
                                        title="{{ __('app.admin.editEvent') }}"
                                        class="px-2 py-1 rounded text-sm text-gray-400 border border-gray-200 hover:text-gray-700 hover:border-gray-400">✏</button>
                                <button x-show="editing" @click="save({{ $event->id }})" :disabled="saving"
                                        class="px-2 py-1 rounded text-xs font-medium text-white bg-green-600 hover:bg-green-700 disabled:opacity-50" x-cloak>
                                    <span x-text="saving ? '…' : t.save"></span>
                                </button>
                                <button x-show="editing" @click="editing = false; resetForm()"
                                        class="px-2 py-1 rounded text-xs font-medium text-gray-600 border border-gray-300 hover:bg-gray-50" x-cloak>×</button>

                                {{-- Uploaders --}}
                                <button @click="openUploaders({{ $event->id }}, '{{ $event->callsign }}')"
                                        title="{{ __('app.admin.uploaders') }}"
                                        class="px-2 py-1 rounded text-sm text-gray-400 border border-gray-200 hover:text-gray-700 hover:border-gray-400">
                                    👥
                                </button>

                                {{-- Diploma --}}
                                @php $hasDiploma = !empty($event->diploma_pdf_path); @endphp
                                <button @click="openDiploma({{ $event->id }}, '{{ $event->callsign }}', {{ $hasDiploma ? 'true' : 'false' }}, @js(['font'=>$event->diploma_font,'spacing'=>$event->diploma_font_spacing,'color'=>$event->diploma_font_color,'offsetX'=>$event->diploma_offset_x,'offsetY'=>$event->diploma_offset_y]))"
                                        title="{{ __('app.admin.diplomaTemplate') }}{{ $hasDiploma ? ' ('.__('app.admin.diplomaConfigured').')' : '' }}"
                                        class="px-2 py-1 rounded text-sm border {{ $hasDiploma ? 'text-gray-700 border-gray-400' : 'text-gray-400 border-gray-200' }} hover:text-gray-700 hover:border-gray-400">
                                    🎓
                                </button>

                                {{-- Diploma criteria --}}
                                @php $hasConditions = !empty($event->diploma_conditions); @endphp
                                <button @click="openConditions({{ $event->id }}, '{{ $event->callsign }}', {{ json_encode($event->diploma_conditions ?: []) }})"
                                        title="{{ __('app.admin.diplomaCriteria') }}{{ $hasConditions ? ' ('.__('app.admin.diplomaConfigured').')' : '' }}"
                                        class="px-2 py-1 rounded text-sm border {{ $hasConditions ? 'text-gray-700 border-gray-400' : 'text-gray-400 border-gray-200' }} hover:text-gray-700 hover:border-gray-400">
                                    🏆
                                </button>

                                {{-- Band/Mode matrix --}}
                                @php $hasBandFilter = !empty($event->allowed_bands_modes); @endphp
                                <button @click="openBandMode({{ $event->id }}, '{{ $event->callsign }}', {{ json_encode($event->allowed_bands_modes ?: []) }})"
                                        title="{{ __('app.admin.bandModeFilter') }}{{ $hasBandFilter ? ' ('.__('app.admin.filterActive').')' : '' }}"
                                        class="px-2 py-1 rounded text-sm border {{ $hasBandFilter ? 'text-gray-700 border-gray-400' : 'text-gray-400 border-gray-200' }} hover:text-gray-700 hover:border-gray-400">
                                    📻
                                </button>

                                {{-- ADIF export --}}
                                <a href="{{ route('admin.events.adif', $event->id) }}"
                                   title="{{ __('app.admin.exportAdif') }}"
                                   class="px-2 py-1 rounded text-sm text-gray-400 border border-gray-200 hover:text-gray-700 hover:border-gray-400">↓</a>

                                @if(!$isProd)
                                <button @click="runEventTest({{ $event->id }}, '{{ $event->callsign }}')"
                                        :disabled="eventTest.running && eventTest.eventId === {{ $event->id }}"
                                        title="{{ __('app.admin.runEventTest') }}"
                                        class="px-2 py-1 rounded text-xs font-semibold text-amber-700 border border-amber-300 bg-amber-50 hover:bg-amber-100 disabled:opacity-50">
                                    TEST
                                </button>
                                @endif

                                {{-- Delete --}}
                                <button @click="confirmDelete({{ $event->id }}, '{{ $event->callsign }}')"
                                        title="{{ __('app.admin.deleteEvent') }}"
                                        class="px-2 py-1 rounded text-sm text-red-300 border border-red-200 hover:text-red-600 hover:border-red-400">🗑</button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-gray-400">{{ __('app.admin.noEvents') }}</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(!$isProd)
        <div class="mt-6 bg-white border border-gray-200 rounded-lg p-6" x-show="eventTest.eventId" x-cloak>
            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-gray-800">{{ __('app.admin.eventTestReport') }}</h2>
                    <p class="text-sm text-gray-500" x-text="eventTest.callsign ? '{{ __('app.admin.event') }} ' + eventTest.callsign : ''"></p>
                </div>
                <div class="text-sm text-gray-500" x-show="eventTest.running">{{ __('app.admin.runningEventTest') }}</div>
            </div>

            <p class="mt-4 text-sm text-red-600" x-show="eventTest.error" x-text="eventTest.error"></p>

            <template x-if="eventTest.report">
                <div class="mt-4 space-y-6">
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                        <div class="rounded border border-gray-200 bg-gray-50 px-4 py-3">
                            <p class="text-xs uppercase tracking-wide text-gray-500">{{ __('app.admin.testScenarios') }}</p>
                            <p class="mt-1 text-xl font-semibold text-gray-900" x-text="eventTest.report.summary.total"></p>
                        </div>
                        <div class="rounded border border-gray-200 bg-gray-50 px-4 py-3">
                            <p class="text-xs uppercase tracking-wide text-gray-500">{{ __('app.admin.expectedEligible') }}</p>
                            <p class="mt-1 text-xl font-semibold text-green-700" x-text="eventTest.report.summary.expected_eligible"></p>
                        </div>
                        <div class="rounded border border-gray-200 bg-gray-50 px-4 py-3">
                            <p class="text-xs uppercase tracking-wide text-gray-500">{{ __('app.admin.expectedIneligible') }}</p>
                            <p class="mt-1 text-xl font-semibold text-gray-900" x-text="eventTest.report.summary.expected_ineligible"></p>
                        </div>
                        <div class="rounded border border-gray-200 bg-gray-50 px-4 py-3">
                            <p class="text-xs uppercase tracking-wide text-gray-500">{{ __('app.admin.generatedQsos') }}</p>
                            <p class="mt-1 text-xl font-semibold text-gray-900" x-text="eventTest.report.dataset.qso_count"></p>
                        </div>
                        <div class="rounded border border-gray-200 bg-gray-50 px-4 py-3">
                            <p class="text-xs uppercase tracking-wide text-gray-500">{{ __('app.admin.unitTestStatus') }}</p>
                            <p class="mt-1 text-sm font-semibold" :class="eventTest.report.phpunit.ok ? 'text-green-700' : 'text-red-600'" x-text="eventTest.report.phpunit.ok ? '{{ __('app.admin.passed') }}' : '{{ __('app.admin.failed') }}'"></p>
                            <p class="mt-1 text-xs text-gray-500" x-text="eventTest.report.phpunit.summary"></p>
                        </div>
                    </div>

                    <div>
                        <h3 class="text-sm font-semibold text-gray-700">{{ __('app.admin.testBreakdown') }}</h3>
                        <div class="mt-3 overflow-x-auto border border-gray-200 rounded-lg">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.callsign') }}</th>
                                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.testScenario') }}</th>
                                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.status') }}</th>
                                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.qsos') }}</th>
                                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.progress') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <template x-for="scenario in eventTest.report.scenarios" :key="scenario.callsign + scenario.label">
                                        <tr>
                                            <td class="px-4 py-3 font-mono text-gray-900" x-text="scenario.callsign"></td>
                                            <td class="px-4 py-3 text-gray-600">
                                                <p class="font-medium text-gray-900" x-text="scenario.label"></p>
                                                <p class="text-xs text-gray-500" x-text="scenario.criteria_key + ' / ' + scenario.operator_type"></p>
                                            </td>
                                            <td class="px-4 py-3">
                                                <span class="inline-flex items-center rounded px-2 py-0.5 text-xs font-medium"
                                                      :class="scenario.status === 'passed' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'"
                                                      x-text="scenario.status === 'passed' ? '{{ __('app.admin.passed') }}' : '{{ __('app.admin.failed') }}'"></span>
                                                <p class="mt-1 text-xs text-gray-500"
                                                   x-text="(scenario.expected_eligible ? '{{ __('app.admin.expectedEligible') }}' : '{{ __('app.admin.expectedIneligible') }}') + ' / ' + (scenario.actual_eligible ? '{{ __('app.admin.eligibleShort') }}' : '{{ __('app.admin.ineligibleShort') }}')"></p>
                                            </td>
                                            <td class="px-4 py-3 text-gray-600" x-text="scenario.qso_count"></td>
                                            <td class="px-4 py-3 text-gray-600 text-xs" x-text="scenario.progress"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div>
                        <h3 class="text-sm font-semibold text-gray-700">{{ __('app.admin.unitTestOutput') }}</h3>
                        <pre class="mt-3 max-h-96 overflow-auto rounded-lg bg-gray-950 px-4 py-3 text-xs text-gray-100" x-text="eventTest.report.phpunit.output"></pre>
                    </div>
                </div>
            </template>
        </div>
        @endif
    </div>

    {{-- ── Users tab ─────────────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'users'" x-cloak>

        {{-- Create user form --}}
        <div class="bg-white border border-gray-200 rounded-lg p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">{{ __('app.admin.createUser') }}</h2>
            <form @submit.prevent="createUser" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.callsign') }} <span class="text-red-500">*</span></label>
                    <input x-model="newUser.callsign" type="text" placeholder="HB9ABC"
                           @input="newUser.callsign = $event.target.value.toUpperCase()"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.role') }} <span class="text-red-500">*</span></label>
                    <select x-model="newUser.role" class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <option value="operator">operator</option>
                        <option value="admin">admin</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.password') }} <span class="text-red-500">*</span></label>
                    <input x-model="newUser.password" type="password" placeholder="{{ __('app.admin.minChars') }}"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.email') }} <span class="text-gray-400 font-normal">({{ __('app.admin.emailOptional') }})</span></label>
                    <input x-model="newUser.email" type="email" placeholder="hb9abc@example.com"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div class="sm:col-span-2 flex items-center justify-between">
                    <span x-show="newUserError" x-text="newUserError" class="text-sm text-red-600"></span>
                    <p class="text-xs text-gray-400">{{ __('app.admin.mustChangePwd') }}</p>
                    <button type="submit" :disabled="newUserSaving"
                            class="ml-auto bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700 disabled:opacity-50">
                        <span x-text="newUserSaving ? t.creating : t.createUserBtn"></span>
                    </button>
                </div>
            </form>
        </div>

        <div class="bg-white border border-gray-200 rounded-lg overflow-hidden">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.callsign') }}</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.name') }}</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.email') }}</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.role') }}</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600"></th>
                        <th class="px-4 py-3 text-right font-medium text-gray-600">{{ __('app.admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($users as $user)
                    <tr x-data="{
                            editing: false,
                            saving: false,
                            role: '{{ $user->role }}',
                            mustChange: {{ $user->must_change_password ? 'true' : 'false' }},
                            form: { name: @js($user->name ?? ''), email: @js($user->email ?? '') },
                            orig: { name: @js($user->name ?? ''), email: @js($user->email ?? '') },
                            async save() {
                                this.saving = true;
                                try {
                                    const res = await fetch('/admin/users/{{ $user->id }}', {
                                        method: 'PATCH',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
                                        },
                                        body: JSON.stringify({ name: this.form.name, email: this.form.email }),
                                    });
                                    if (!res.ok) throw new Error((await res.json()).message ?? 'Error');
                                    this.orig = { ...this.form };
                                    this.editing = false;
                                } catch(e) { alert(e.message); }
                                finally { this.saving = false; }
                            },
                            reset() { this.form = { ...this.orig }; this.editing = false; },
                            async patchUser(id, data) {
                                try {
                                    const res = await fetch(`/admin/users/${id}`, {
                                        method: 'PATCH',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
                                        },
                                        body: JSON.stringify(data),
                                    });
                                    if (!res.ok) throw new Error((await res.json()).message ?? 'Error');
                                } catch(e) { alert(e.message); window.location.reload(); }
                            }
                        }"
                        class="{{ $user->is_active ? '' : 'bg-gray-50 [&>td:not(:last-child)]:opacity-50' }}">
                        <td class="px-4 py-3 font-mono font-bold text-gray-900">
                            {{ $user->callsign() ?? '—' }}
                            @unless($user->is_active)
                                <span class="ml-1 px-1.5 py-0.5 text-[10px] font-bold uppercase rounded bg-red-100 text-red-600">{{ __('app.admin.inactive') }}</span>
                            @endunless
                        </td>
                        <td class="px-4 py-3 text-gray-700">
                            <span x-show="!editing" x-text="orig.name || '—'"></span>
                            <input x-show="editing" x-model="form.name" type="text" :placeholder="t.fullName"
                                   class="border border-gray-300 rounded px-2 py-1 text-sm w-36 focus:outline-none focus:ring-1 focus:ring-indigo-400" x-cloak>
                        </td>
                        <td class="px-4 py-3 text-gray-500">
                            <span x-show="!editing" x-text="orig.email || '—'"></span>
                            <input x-show="editing" x-model="form.email" type="email" placeholder="email@example.com"
                                   class="border border-gray-300 rounded px-2 py-1 text-sm w-44 focus:outline-none focus:ring-1 focus:ring-indigo-400" x-cloak>
                        </td>
                        <td class="px-4 py-3">
                            <select x-model="role" @change="patchUser({{ $user->id }}, { role })"
                                    class="border border-gray-300 rounded px-2 py-1 text-xs">
                                <option value="operator">operator</option>
                                <option value="admin">admin</option>
                            </select>
                        </td>
                        <td class="px-4 py-3">
                            <label class="inline-flex items-center gap-1.5 text-xs text-gray-500 cursor-pointer">
                                <input type="checkbox" x-model="mustChange"
                                       @change="patchUser({{ $user->id }}, { must_change_password: mustChange })"
                                       class="rounded border-gray-300 text-indigo-600">
                                {{ __('app.admin.forcePwdChange') }}
                            </label>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <button x-show="!editing" @click="editing = true"
                                        title="{{ __('app.admin.editUser') }}"
                                        class="px-2 py-1 rounded text-sm text-gray-400 border border-gray-200 hover:text-gray-700 hover:border-gray-400">✏</button>
                                <button x-show="editing" @click="save()" :disabled="saving"
                                        class="px-2 py-1 rounded text-xs font-medium text-white bg-green-600 hover:bg-green-700 disabled:opacity-50" x-cloak>
                                    <span x-text="saving ? '…' : t.save"></span>
                                </button>
                                <button x-show="editing" @click="reset()"
                                        class="px-2 py-1 rounded text-xs font-medium text-gray-600 border border-gray-300 hover:bg-gray-50" x-cloak>×</button>
                                <button x-show="!editing" @click="sendReset({{ $user->id }}, '{{ $user->callsign() }}')"
                                        title="{{ __('app.admin.resetPasswordTitle') }}"
                                        class="text-blue-600 hover:underline text-xs font-medium px-1">{{ __('app.admin.resetPassword') }}</button>
                                @if(auth()->id() !== $user->id)
                                    @if($user->is_active)
                                    <button @click="deactivateUser({{ $user->id }}, '{{ $user->callsign() }}')"
                                            title="{{ __('app.admin.deactivateUser') }}"
                                            class="px-2 py-1 rounded text-xs font-medium text-orange-600 border border-orange-200 hover:bg-orange-50">{{ __('app.admin.deactivateUser') }}</button>
                                    @else
                                    <button @click="reactivateUser({{ $user->id }}, '{{ $user->callsign() }}')"
                                            title="{{ __('app.admin.reactivateUser') }}"
                                            class="px-2 py-1 rounded text-xs font-medium text-green-600 border border-green-200 hover:bg-green-50">{{ __('app.admin.reactivateUser') }}</button>
                                    @endif
                                    <button @click="deleteUser({{ $user->id }}, '{{ $user->callsign() }}')"
                                            title="{{ __('app.admin.deleteUser') }}"
                                            class="px-2 py-1 rounded text-xs font-medium text-red-600 border border-red-200 hover:bg-red-50">{{ __('app.admin.deleteUser') }}</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-gray-400">{{ __('app.admin.noUsers') }}</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ── Awards tab ────────────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'awards'" x-cloak>
        <div class="mb-4 flex items-center gap-3">
            <label class="text-sm font-medium text-gray-700">{{ __('app.admin.event') }}</label>
            <select x-model="awardsEventId" @change="loadAwards()" class="border border-gray-300 rounded px-3 py-1.5 text-sm">
                <option value="">{{ __('app.admin.selectEvent') }}</option>
                @foreach ($events as $event)
                <option value="{{ $event->id }}">{{ $event->callsign }} ({{ $event->slug }})</option>
                @endforeach
            </select>
        </div>

        <div class="bg-white border border-gray-200 rounded-lg overflow-hidden">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.awardNo') }}</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.callsign') }}</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.mode') }}</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.issued') }}</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.pdf') }}</th>
                        <th class="px-4 py-3 text-right font-medium text-gray-600">{{ __('app.admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <template x-if="awards.length === 0">
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">
                            <span x-text="awardsEventId ? t.noAwards : t.selectEventAbove"></span>
                        </td></tr>
                    </template>
                    <template x-for="a in awards" :key="a.id">
                        <tr>
                            <td class="px-4 py-3 font-mono text-gray-700" x-text="a.award_no"></td>
                            <td class="px-4 py-3 font-bold text-gray-900" x-text="a.callsign"></td>
                            <td class="px-4 py-3 text-gray-600">
                                <span x-text="a.mode ?? '—'"></span>
                                <span x-show="a.award_type === 'swl'"
                                      class="ml-1.5 text-xs font-semibold bg-purple-100 text-purple-700 px-1.5 py-0.5 rounded">SWL</span>
                            </td>
                            <td class="px-4 py-3 text-gray-500 text-xs" x-text="a.issued_at ? new Date(a.issued_at).toLocaleDateString() : '—'"></td>
                            <td class="px-4 py-3">
                                <span x-show="a.pdf_path" class="text-green-600 text-xs font-medium" x-text="'✓ ' + t.stored"></span>
                                <span x-show="!a.pdf_path" class="text-gray-400 text-xs">—</span>
                            </td>
                            <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                <button x-show="a.pdf_path" @click="deletePdf(a)"
                                        class="text-orange-600 hover:underline text-xs font-medium" x-text="t.clearPdf"></button>
                                <button @click="deleteAward(a)"
                                        class="text-red-600 hover:underline text-xs font-medium" x-text="t.delete"></button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    {{-- ── Logs tab ──────────────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'logs'" x-cloak>
        <div class="mb-4 flex items-center gap-3">
            <label class="text-sm font-medium text-gray-700">{{ __('app.admin.filterByEvent') }}</label>
            <select x-model="logsEventId" @change="loadLogs()" class="border border-gray-300 rounded px-3 py-1.5 text-sm">
                <option value="">{{ __('app.admin.allEvents') }}</option>
                @foreach ($events as $event)
                <option value="{{ $event->id }}">{{ $event->callsign }}</option>
                @endforeach
            </select>
            <button @click="loadLogs()" class="text-indigo-600 hover:underline text-sm mr-auto">{{ __('app.admin.refresh') }}</button>
            <button @click="openUploadModal()" class="bg-indigo-600 text-white px-3 py-1.5 rounded text-sm font-medium hover:bg-indigo-700">
                {{ __('app.admin.uploadAdif') }}
            </button>
        </div>

        <div class="bg-white border border-gray-200 rounded-lg overflow-hidden">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.callsign') }}</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.event') }}</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.file') }}</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.qsos') }}</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">{{ __('app.admin.uploaded') }}</th>
                        <th class="px-4 py-3 text-right font-medium text-gray-600">{{ __('app.admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <template x-if="logs.data && logs.data.length === 0">
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">{{ __('app.admin.noLogs') }}</td></tr>
                    </template>
                    <template x-for="log in (logs.data || [])" :key="log.id">
                        <tr>
                            <td class="px-4 py-3 font-bold font-mono text-gray-900" x-text="log.profile?.callsign ?? '—'"></td>
                            <td class="px-4 py-3 text-gray-600" x-text="log.event?.callsign ?? '—'"></td>
                            <td class="px-4 py-3 text-gray-500 text-xs truncate max-w-xs" x-text="log.filename"></td>
                            <td class="px-4 py-3 text-gray-700" x-text="log.qsos_count ?? '—'"></td>
                            <td class="px-4 py-3 text-gray-500 text-xs" x-text="log.uploaded_at ? new Date(log.uploaded_at).toLocaleString() : '—'"></td>
                            <td class="px-4 py-3 text-right flex items-center justify-end gap-3">
                                    <a :href="`/dashboard/logbook?profile_id=${log.profile_id}&event_id=${log.event_id}&timestamp=${log.uploaded_at}`"
                                       class="text-indigo-600 hover:underline text-xs font-medium" x-text="t.showQsos"></a>
                                <button @click="deleteLog(log)"
                                        class="text-red-600 hover:underline text-xs font-medium" x-text="t.delete"></button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
            {{-- Pagination info --}}
            <div x-show="logs.last_page > 1" class="px-4 py-3 bg-gray-50 border-t border-gray-100 flex items-center justify-between text-sm text-gray-600">
                <span>{{ __('app.admin.page') }} <span x-text="logs.current_page"></span> {{ __('app.admin.of') }} <span x-text="logs.last_page"></span></span>
                <div class="flex gap-2">
                    <button @click="logsPage--; loadLogs()" :disabled="logs.current_page <= 1"
                            class="px-3 py-1 border border-gray-300 rounded hover:bg-gray-100 disabled:opacity-40">{{ __('app.admin.prev') }}</button>
                    <button @click="logsPage++; loadLogs()" :disabled="logs.current_page >= logs.last_page"
                            class="px-3 py-1 border border-gray-300 rounded hover:bg-gray-100 disabled:opacity-40">{{ __('app.admin.next') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ── LoTW tab ─────────────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'lotw'" x-cloak>
        <div class="bg-white border border-gray-200 rounded-lg p-6 space-y-5">
            <div>
                <h2 class="text-lg font-semibold text-gray-800 mb-1">{{ __('app.admin.lotwTitle') }}</h2>
                <p class="text-sm text-gray-500">{{ __('app.admin.lotwDesc') }}</p>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.selectEventLabel') }}</label>
                <select x-model="lotwEventId" @change="lotwLoadEvent()"
                        class="border border-gray-300 rounded px-3 py-2 text-sm w-full max-w-xs">
                    <option value="">{{ __('app.admin.chooseEvent') }}</option>
                    @foreach($events as $event)
                    <option value="{{ $event->id }}">{{ $event->callsign }}{{ $event->name ? ' — ' . $event->name : '' }}</option>
                    @endforeach
                </select>
            </div>

            <template x-if="lotwEventId">
                <div class="space-y-4 pt-2 border-t border-gray-100">

                    {{-- LoTW config fields --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.lotwCallsign') }}</label>
                            <input x-model="lotwForm.lotw_callsign" type="text" placeholder="HB9VC"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400 uppercase">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.lotwUsername') }}</label>
                            <input x-model="lotwForm.lotw_username" type="text"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.lotwPassword') }}</label>
                            <input x-model="lotwForm.lotw_password" type="password"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.certPassword') }}</label>
                            <input x-model="lotwForm.lotw_cert_password" type="password"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                    </div>

                    <div class="flex items-center gap-3">
                        <button @click="lotwSaveConfig()" :disabled="lotwSaving"
                                class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700 disabled:opacity-50">
                            <span x-text="lotwSaving ? t.saving : t.saveConfig"></span>
                        </button>
                        <span x-show="lotwSaveMsg" x-text="lotwSaveMsg" class="text-sm text-green-600"></span>
                    </div>

                    {{-- Certificate upload --}}
                    <div class="pt-4 border-t border-gray-100">
                        <p class="text-xs font-medium text-gray-700 mb-2">{{ __('app.admin.tqslCert') }}</p>
                        <div x-show="lotwForm.lotw_cert_path" class="flex items-center gap-3 mb-2">
                            <p class="text-xs text-green-700">✓ {{ __('app.admin.certUploaded') }} <span x-text="lotwForm.lotw_cert_path" class="font-mono"></span></p>
                            <button @click="lotwDeleteCert()" type="button" title="{{ __('app.admin.deleteCert') }}"
                                    class="text-red-600 hover:text-red-800">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M9 2a1 1 0 00-.894.553L7.382 4H4a1 1 0 000 2v10a2 2 0 002 2h8a2 2 0 002-2V6a1 1 0 100-2h-3.382l-.724-1.447A1 1 0 0011 2H9zM7 8a1 1 0 012 0v6a1 1 0 11-2 0V8zm5-1a1 1 0 00-1 1v6a1 1 0 102 0V8a1 1 0 00-1-1z" clip-rule="evenodd" />
                                </svg>
                            </button>
                        </div>
                        <p x-show="!lotwForm.lotw_cert_path" class="text-xs text-amber-600 mb-2">{{ __('app.admin.noCert') }}</p>
                        <form @submit.prevent="lotwUploadCert()" class="flex gap-2">
                            <input type="file" accept=".p12,.p12b" x-ref="lotwCertFile"
                                   class="text-sm text-gray-600 file:mr-2 file:py-1 file:px-3 file:border file:border-gray-300 file:rounded file:text-xs file:bg-white file:text-gray-700 hover:file:bg-gray-50">
                            <button type="submit" :disabled="lotwCertUploading"
                                    class="bg-gray-700 text-white px-4 py-2 rounded text-sm font-medium hover:bg-gray-800 disabled:opacity-50">
                                <span x-text="lotwCertUploading ? t.uploading : t.uploadCert"></span>
                            </button>
                        </form>
                        <p x-show="lotwCertError" x-text="lotwCertError" class="mt-1 text-sm text-red-600"></p>
                    </div>

                    {{-- Submit --}}
                    <div class="pt-4 border-t border-gray-100 flex items-center gap-4">
                        <button @click="lotwSubmit()" :disabled="lotwSubmitting"
                                class="bg-green-700 text-white px-5 py-2 rounded text-sm font-semibold hover:bg-green-800 disabled:opacity-50">
                            <span x-text="lotwSubmitting ? t.submitting : t.submitLotw"></span>
                        </button>
                        <span x-show="lotwResult" x-text="lotwResult"
                              :class="lotwResultNeutral ? 'text-gray-500' : (lotwResultOk ? 'text-green-700' : 'text-red-600')"
                              class="text-sm font-medium"></span>
                        <span x-show="lotwForm.lotw_last_sync_at" class="text-xs text-gray-400">
                            {{ __('app.admin.lastSync') }} <span x-text="lotwForm.lotw_last_sync_at ? new Date(lotwForm.lotw_last_sync_at).toLocaleString() : ''"></span>
                        </span>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- ── QRZ tab ──────────────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'qrz'" x-cloak>
        <div class="bg-white border border-gray-200 rounded-lg p-6 space-y-5">
            <div>
                <h2 class="text-lg font-semibold text-gray-800 mb-1">{{ __('app.admin.qrzTitle') }}</h2>
                <p class="text-sm text-gray-500">{{ __('app.admin.qrzDesc') }}</p>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.selectEventLabel') }}</label>
                <select x-model="qrzEventId" @change="qrzLoadEvent()"
                        class="border border-gray-300 rounded px-3 py-2 text-sm w-full max-w-xs">
                    <option value="">{{ __('app.admin.chooseEvent') }}</option>
                    @foreach($events as $event)
                    <option value="{{ $event->id }}">{{ $event->callsign }}{{ $event->name ? ' — ' . $event->name : '' }}</option>
                    @endforeach
                </select>
            </div>

            <template x-if="qrzEventId">
                <div class="space-y-4 pt-2 border-t border-gray-100">
                    <div class="max-w-sm">
                        <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.qrzApiKey') }}</label>
                        <input x-model="qrzForm.qrz_api_key" type="text" placeholder="Your QRZ logbook API key"
                               class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <p class="text-xs text-gray-400 mt-1">{{ __('app.admin.qrzApiKeyHint') }}</p>
                    </div>


                    <div class="flex items-center gap-3">
                        <button @click="qrzSaveConfig()" :disabled="qrzSaving"
                                class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700 disabled:opacity-50">
                            <span x-text="qrzSaving ? t.saving : t.saveConfig"></span>
                        </button>
                        <span x-show="qrzSaveMsg" x-text="qrzSaveMsg" class="text-sm text-green-600"></span>
                    </div>

                    <div class="pt-4 border-t border-gray-100 flex items-center gap-4">
                        <button @click="qrzSubmit()" :disabled="qrzSubmitting"
                                class="bg-red-700 text-white px-5 py-2 rounded text-sm font-semibold hover:bg-red-800 disabled:opacity-50">
                            <span x-text="qrzSubmitting ? t.submitting : t.submitQrz"></span>
                        </button>
                        <span x-show="qrzResult" x-text="qrzResult"
                              :class="qrzResultOk ? 'text-green-700' : 'text-red-600'"
                              class="text-sm font-medium"></span>
                        <span x-show="qrzForm.qrz_last_sync_at" class="text-xs text-gray-400">
                            {{ __('app.admin.lastSync') }} <span x-text="qrzForm.qrz_last_sync_at ? new Date(qrzForm.qrz_last_sync_at).toLocaleString() : ''"></span>
                        </span>
                    </div>
                </div>
            </template>
        </div>
    </div>

     {{-- ── QRZ Status tab ──────────────────────────────────────────────────── --}}
     <div x-show="activeTab === 'qrz-status'" x-cloak>
         <div class="bg-white border border-gray-200 rounded-lg p-6">
             <h2 class="text-lg font-semibold text-gray-800 mb-4">QRZ.com On-Air Status Images</h2>
             <p class="text-sm text-gray-500 mb-6">Add these image links to your QRZ.com profile biography to display your on-air status:</p>
             
             <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                 @foreach($events as $event)
                 <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                     <h3 class="text-sm font-bold text-blue-900 mb-2">{{ $event->callsign }}{{ $event->name ? ' — ' . $event->name : '' }}</h3>
                     <div class="space-y-3">
                         <div>
                             <p class="text-xs text-blue-700 mb-1">Image URL:</p>
                             <code class="bg-white border border-blue-200 px-2 py-1 rounded text-[10px] font-mono text-blue-800 select-all block">
                                 {{ route('event.status-image', $event->slug) }}
                             </code>
                         </div>
                         <div>
                             <p class="text-xs text-blue-700 mb-1">HTML Code:</p>
                             <code class="bg-white border border-blue-200 px-2 py-1 rounded text-[10px] font-mono text-blue-800 select-all block">
                                 &lt;img src="{{ route('event.status-image', $event->slug) }}" /&gt;
                             </code>
                         </div>
                         <div>
                             <p class="text-xs text-blue-700 mb-1">Preview:</p>
                             <img src="{{ route('event.status-image', $event->slug) }}" alt="Status Preview" class="h-20 border border-blue-200 rounded">
                         </div>
                     </div>
                 </div>
                 @endforeach
             </div>
         </div>
     </div>

    {{-- ── Backup/Restore tab ──────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'backup'" x-cloak>

        {{-- ═══ Region 1: Full backup/restore ═══════════════════════════════ --}}
        <div class="bg-white border border-gray-200 rounded-lg p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-1">{{ __('app.admin.fullBackupTitle') }}</h2>
            <p class="text-sm text-gray-500 mb-4">{{ __('app.admin.fullBackupDesc') }}</p>
            <div class="flex items-center gap-3">
                <button @click="createBackup()" :disabled="backupCreating"
                        class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700 disabled:opacity-50">
                    <span x-text="backupCreating ? '{{ __('app.admin.creating') }}' : '{{ __('app.admin.createBackupBtn') }}'"></span>
                </button>
                <span x-show="backupLast" x-text="backupLast" class="text-sm text-gray-500"></span>
            </div>
        </div>

        {{-- Restore from uploaded file (works for any scope) --}}
        <div class="bg-white border border-gray-200 rounded-lg p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">{{ __('app.admin.restoreFromFile') }}</h2>
            <div class="flex items-center gap-3 flex-wrap">
                <input type="file" x-ref="uploadBackupFile" accept=".zip,application/zip,application/x-zip-compressed"
                       class="text-sm text-gray-600 file:bg-gray-100 file:border-0 file:mr-3 file:px-3 file:py-1.5 file:rounded file:text-xs file:font-medium hover:file:bg-gray-200">
                <button @click="uploadAndRestore()" :disabled="backupUploading"
                        class="bg-amber-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-amber-700 disabled:opacity-50">
                    <span x-text="backupUploading ? '{{ __('app.admin.uploading') }}' : '{{ __('app.admin.uploadRestoreBtn') }}'"></span>
                </button>
            </div>
            <p class="mt-2 text-sm text-gray-500">{{ __('app.admin.uploadRestoreInfo') }}</p>
        </div>

        {{-- ═══ Region 2: Users backup/restore ══════════════════════════════ --}}
        <div class="bg-white border border-gray-200 rounded-lg p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-1">{{ __('app.admin.usersBackupTitle') }}</h2>
            <p class="text-sm text-gray-500 mb-4">{{ __('app.admin.usersBackupDesc') }}</p>
            <div class="flex items-center gap-3">
                <button @click="createUsersBackup()" :disabled="usersBackupCreating"
                        class="bg-emerald-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-emerald-700 disabled:opacity-50">
                    <span x-text="usersBackupCreating ? '{{ __('app.admin.creating') }}' : '{{ __('app.admin.usersBackupBtn') }}'"></span>
                </button>
                <span x-show="usersBackupLast" x-text="usersBackupLast" class="text-sm text-gray-500"></span>
            </div>
        </div>

        {{-- ═══ Region 3: Event backup/restore ══════════════════════════════ --}}
        <div class="bg-white border border-gray-200 rounded-lg p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-1">{{ __('app.admin.eventBackupTitle') }}</h2>
            <p class="text-sm text-gray-500 mb-4">{{ __('app.admin.eventBackupDesc') }}</p>
            <div class="flex items-center gap-3 flex-wrap">
                <select x-model="eventBackupId"
                        class="border border-gray-300 rounded px-3 py-2 text-sm min-w-[280px]">
                    <option value="">{{ __('app.admin.selectEvent') }}</option>
                    <template x-for="ev in eventsForBackup" :key="ev.id">
                        <option :value="ev.id"
                                x-text="ev.callsign + ' — ' + ev.name + ' (' + (ev.start_date ? ev.start_date.substring(0,10) : '') + ')'"></option>
                    </template>
                </select>
                <button @click="createEventBackup()" :disabled="eventBackupCreating || !eventBackupId"
                        class="bg-sky-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-sky-700 disabled:opacity-50">
                    <span x-text="eventBackupCreating ? '{{ __('app.admin.creating') }}' : '{{ __('app.admin.eventBackupBtn') }}'"></span>
                </button>
                <span x-show="eventBackupLast" x-text="eventBackupLast" class="text-sm text-gray-500"></span>
            </div>
            <p class="mt-3 text-xs text-gray-500">{{ __('app.admin.eventRestoreNote') }}</p>
        </div>

        {{-- ═══ Backup list (all scopes) ═════════════════════════════════════ --}}
        <div class="bg-white border border-gray-200 rounded-lg overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                <h2 class="text-lg font-semibold text-gray-800">{{ __('app.admin.backupList') }}</h2>
                <button @click="loadBackups()"
                        class="text-xs text-indigo-600 hover:underline font-medium">
                    {{ __('app.admin.refresh') }}
                </button>
            </div>

            <div x-show="backups.length === 0" class="px-6 py-8 text-center text-gray-400">
                {{ __('app.admin.noBackups') }}
            </div>

            <table x-show="backups.length > 0" x-cloak class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left font-medium text-gray-600">{{ __('app.admin.backupScope') }}</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-600">{{ __('app.admin.backupFile') }}</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-600">{{ __('app.admin.backupSize') }}</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-600">{{ __('app.admin.backupCreated') }}</th>
                        <th class="px-4 py-2 text-right font-medium text-gray-600">{{ __('app.admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <template x-for="b in backups" :key="b.filename">
                        <tr>
                            <td class="px-4 py-2">
                                <span :class="{
                                        'bg-indigo-100 text-indigo-800': b.scope === 'full',
                                        'bg-emerald-100 text-emerald-800': b.scope === 'users',
                                        'bg-sky-100 text-sky-800': b.scope === 'event',
                                      }"
                                      class="inline-block px-2 py-0.5 rounded text-xs font-semibold uppercase"
                                      x-text="b.scope"></span>
                            </td>
                            <td class="px-4 py-2 font-mono text-xs" x-text="b.filename"></td>
                            <td class="px-4 py-2 text-gray-600" x-text="formatBytes(b.size)"></td>
                            <td class="px-4 py-2 text-gray-600" x-text="b.created_at_formatted"></td>
                            <td class="px-4 py-2 text-right whitespace-nowrap">
                                <a :href="'{{ url('admin/backup/download') }}/' + encodeURIComponent(b.filename)"
                                   class="text-indigo-600 hover:underline text-xs font-medium mr-3">
                                   {{ __('app.admin.download') }}
                                </a>
                                <button @click="restoreBackup(b.filename, b.scope)"
                                        class="text-green-600 hover:underline text-xs font-medium mr-3">
                                    {{ __('app.admin.restore') }}
                                </button>
                                <button @click="deleteBackup(b.filename)"
                                        class="text-red-600 hover:underline text-xs font-medium">
                                    {{ __('app.admin.delete') }}
                                </button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    {{-- ── Sessions tab (moved to /dashboard/activity) ───────────────────────── --}}
    <div x-show="activeTab === 'sessions'" x-cloak>
        <div class="space-y-6">
            <div class="bg-white border border-gray-200 rounded-lg p-5">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-lg font-semibold text-gray-800">{{ __('app.session.auditTitle') }}</h2>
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
                                          :class="ev.status === 'running'
                                              ? 'bg-green-100 text-green-700'
                                              : 'bg-gray-100 text-gray-500'"
                                          x-text="ev.status === 'running' ? '{{ __('app.session.statusRunning') }}' : '{{ __('app.session.statusEnded') }}'"></span>
                                </label>
                            </template>
                        </div>
                    </div>

                    {{-- Selected event tags --}}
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

            {{-- Section 1: Currently On Air --}}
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
                    <span class="text-xs text-gray-400 ml-1"
                          x-text="'(' + sessionsData.filter(s => s.active).length + ')'"></span>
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
                                    <th class="w-20"></th>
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
                                            <span class="px-1.5 py-0.5 rounded text-xs font-semibold text-white"
                                                  :class="modeClass(s.mode)" x-text="s.mode"></span>
                                        </td>
                                        <td class="px-4 py-2 text-gray-600 whitespace-nowrap tabular-nums" x-text="fmtUtc(s.started_at)"></td>
                                        <td class="px-4 py-2 text-gray-500 tabular-nums" x-text="sessionsLiveDuration(s.started_at)"></td>
                                        <td class="px-4 py-2 text-right">
                                            <button @click="sessionsForceEnd(s)" class="text-xs text-red-600 hover:underline">{{ __('app.session.forceEnd') }}</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>

            {{-- Section 2: Session History Gantt --}}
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
                            <template x-for="band in sessionsGanttBands" :key="band">
                                <div class="flex border-t border-gray-100">
                                    <div class="w-14 shrink-0 text-xs font-mono font-semibold text-gray-600 flex items-center px-1"
                                         x-text="band"></div>
                                    <div class="flex-1 relative bg-gray-50/40"
                                         :style="`height:${sessionsGanttLaneCount(band) * 22 + 4}px`">
                                        <template x-for="h in 24" :key="'g'+h">
                                            <div class="absolute top-0 bottom-0 border-l border-gray-100"
                                                 :style="`left:${(h-1)/24*100}%`"></div>
                                        </template>
                                        {{-- Now marker --}}
                                        <template x-if="sessionsGanttIsToday">
                                            <div class="absolute top-0 bottom-0 w-0.5 bg-red-400 z-20"
                                                 :style="`left:${sessionsGanttNowPct}%`"></div>
                                        </template>
                                        {{-- Session bars --}}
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

                {{-- Mode legend --}}
                <div class="mt-3 flex flex-wrap gap-3" x-show="sessionsGanttUsedModes.length > 0">
                    <template x-for="[mode, color] in sessionsGanttUsedModes" :key="mode">
                        <span class="inline-flex items-center gap-1 text-[10px] text-gray-500">
                            <span class="w-3 h-2 rounded-sm inline-block" :style="`background:${color}`"></span>
                            <span x-text="mode"></span>
                        </span>
                    </template>
                </div>
            </div>

            {{-- Section 3: Audit Table --}}
            <div class="bg-white border border-gray-200 rounded-lg p-5">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                    <h3 class="text-base font-semibold text-gray-800">
                        {{ __('app.session.auditTitle') }}
                        <span class="font-normal text-gray-400 ml-1" x-text="`(${sessionsFiltered.length})`"></span>
                    </h3>
                    {{-- Inline filters --}}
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
                                    <th class="w-20"></th>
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
                                            <span class="px-1.5 py-0.5 rounded text-xs font-semibold text-white"
                                                  :class="modeClass(s.mode)" x-text="s.mode"></span>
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
                                        <td class="px-4 py-2 text-gray-500 tabular-nums"
                                            x-text="s.duration_s ? fmtDuration(s.duration_s) : '—'"></td>
                                        <td class="px-4 py-2 text-right">
                                            <button x-show="s.active" @click="sessionsForceEnd(s)"
                                                    class="text-xs text-red-600 hover:underline">{{ __('app.session.forceEnd') }}</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>

        </div>
    </div>

    {{-- ── Diploma template modal ───────────────────────────────────────────── --}}
    <div x-show="diplomaModal.open" x-cloak
         class="fixed inset-0 bg-black/50 flex items-start justify-center z-50 p-4 overflow-y-auto"
         @click.self="diplomaModal.open = false">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-5xl my-8 p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-gray-900">
                    {{ __('app.admin.diplomaTemplateTitle') }} — <span x-text="diplomaModal.callsign"></span>
                </h3>
                <button @click="diplomaModal.open = false" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
            </div>

            {{-- Template upload section --}}
            <div class="mb-4 text-sm text-gray-600 space-y-1">
                <p x-show="diplomaModal.hasTemplate" class="text-green-700 font-medium">&#10003; {{ __('app.admin.templateUploaded') }}</p>
                <p x-show="!diplomaModal.hasTemplate" class="text-amber-600">{{ __('app.admin.noTemplate') }}</p>
                <p class="text-gray-400 text-xs">{{ __('app.admin.templateHint') }}</p>
            </div>

            <form @submit.prevent="uploadTemplate" class="flex gap-2 mb-3">
                <input type="file" accept=".pdf" x-ref="templateFile"
                       class="flex-1 text-sm text-gray-600 file:mr-2 file:py-1 file:px-3 file:border file:border-gray-300 file:rounded file:text-xs file:bg-white file:text-gray-700 hover:file:bg-gray-50">
                <button type="submit" :disabled="diplomaModal.saving"
                        class="bg-purple-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-purple-700 disabled:opacity-50">
                    <span x-text="diplomaModal.saving ? t.uploading : t.upload"></span>
                </button>
            </form>

            <div x-show="diplomaModal.hasTemplate" class="mb-2" x-cloak>
                <button @click="deleteTemplate()"
                        class="text-red-600 border border-red-200 px-3 py-1.5 rounded text-xs hover:bg-red-50">
                    {{ __('app.admin.removeTemplate') }}
                </button>
            </div>

            <p x-show="diplomaModal.error" x-text="diplomaModal.error" class="mb-3 text-sm text-red-600"></p>

            {{-- Custom fonts section --}}
            <div class="mt-5 pt-5 border-t border-gray-100">
                <h4 class="text-sm font-semibold text-gray-800 mb-1">{{ __('app.admin.customFonts') }}</h4>
                <p class="text-xs text-gray-400 mb-3">{{ __('app.admin.customFontsDesc') }}</p>

                <form @submit.prevent="uploadFont" class="flex gap-2 mb-3">
                    <input type="file" accept=".ttf,.otf" x-ref="fontFile"
                           class="flex-1 text-sm text-gray-600 file:mr-2 file:py-1 file:px-3 file:border file:border-gray-300 file:rounded file:text-xs file:bg-white file:text-gray-700 hover:file:bg-gray-50">
                    <button type="submit" :disabled="diplomaModal.fontUploading"
                            class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700 disabled:opacity-50 shrink-0">
                        <span x-text="diplomaModal.fontUploading ? t.converting : t.uploadFont"></span>
                    </button>
                </form>

                <p x-show="diplomaModal.fontError" x-text="diplomaModal.fontError" class="text-sm text-red-600 mb-2"></p>

                <div x-show="diplomaModal.fonts.length > 0" class="flex flex-wrap gap-2">
                    <template x-for="f in diplomaModal.fonts" :key="f.slug">
                        <div class="flex items-center gap-1.5 bg-gray-100 rounded px-2 py-1 text-xs text-gray-700">
                            <span x-text="f.slug" class="font-mono"></span>
                            <button @click="deleteFont(f.slug)" class="text-red-400 hover:text-red-600 ml-1 leading-none"
                                    :title="t.removeFont">×</button>
                        </div>
                    </template>
                </div>
                <p x-show="diplomaModal.fonts.length === 0" class="text-xs text-gray-400">{{ __('app.admin.noFonts') }}</p>
            </div>

            {{-- Typography section (event-level) --}}
            <div class="mt-5 pt-5 border-t border-gray-100">
                <h4 class="text-sm font-semibold text-gray-800 mb-3">{{ __('app.admin.typography') }}</h4>
                <p class="text-xs text-gray-400 mb-3">{{ __('app.admin.typographyDesc') }}</p>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">{{ __('app.admin.fontFamily') }}</label>
                        <select x-model="diplomaModal.font"
                                class="w-full border border-gray-300 rounded px-2 py-1 text-xs focus:outline-none focus:ring-1 focus:ring-purple-400">
                            <option value="">{{ __('app.admin.helveticaDefault') }}</option>
                            <option value="helvetica">Helvetica</option>
                            <option value="times">Times</option>
                            <option value="courier">Courier</option>
                            <template x-for="f in diplomaModal.fonts" :key="f.slug">
                                <option :value="f.slug" x-text="f.slug"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">{{ __('app.admin.letterSpacing') }}</label>
                        <input type="number" x-model="diplomaModal.spacing"
                               placeholder="0" min="0" max="50" step="0.5"
                               class="w-full border border-gray-300 rounded px-2 py-1 text-xs focus:outline-none focus:ring-1 focus:ring-purple-400">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">{{ __('app.admin.textColor') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="color"
                                   :value="diplomaModal.color || '#000000'"
                                   @input="diplomaModal.color = $event.target.value"
                                   class="w-8 h-8 rounded border border-gray-300 cursor-pointer p-0.5">
                            <span class="text-xs text-gray-400 font-mono" x-text="diplomaModal.color || '#000000'"></span>
                        </div>
                    </div>
                </div>

                {{-- Global position offset --}}
                <div class="mt-3">
                    <p class="text-xs text-gray-400 mb-2">{{ __('app.admin.globalOffset') }}</p>
                    <div class="flex items-center gap-3">
                        <div class="flex items-center gap-1.5">
                            <label class="text-xs text-gray-500 whitespace-nowrap">{{ __('app.admin.offsetX') }}</label>
                            <input type="number" x-model="diplomaModal.offsetX"
                                   placeholder="0" step="0.5"
                                   class="border border-gray-300 rounded px-2 py-1 text-xs w-20 focus:outline-none focus:ring-1 focus:ring-purple-400">
                            <span class="text-xs text-gray-400">mm</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <label class="text-xs text-gray-500 whitespace-nowrap">{{ __('app.admin.offsetY') }}</label>
                            <input type="number" x-model="diplomaModal.offsetY"
                                   placeholder="0" step="0.5"
                                   class="border border-gray-300 rounded px-2 py-1 text-xs w-20 focus:outline-none focus:ring-1 focus:ring-purple-400">
                            <span class="text-xs text-gray-400">mm</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Field mapping section --}}
            <div x-show="diplomaModal.hasTemplate" x-cloak class="mt-5 pt-5 border-t border-gray-100">
                <h4 class="text-sm font-semibold text-gray-800 mb-3">{{ __('app.admin.fieldMapping') }}</h4>
                <p class="text-xs text-gray-400 mb-4">{{ __('app.admin.fieldMappingDesc') }}</p>

                <div x-show="diplomaModal.fieldsLoading" class="text-xs text-gray-400 py-2">{{ __('app.admin.loadingFields') }}</div>
                <p x-show="diplomaModal.fieldsError" x-text="diplomaModal.fieldsError" class="text-sm text-red-600 mb-2"></p>

                <div x-show="!diplomaModal.fieldsLoading && diplomaModal.fields.length === 0 && !diplomaModal.fieldsError"
                     class="text-xs text-amber-600 bg-amber-50 border border-amber-200 rounded px-3 py-2 mb-3">
                    {{ __('app.admin.noAcroForm') }}
                </div>

                <div x-show="diplomaModal.fields.length > 0" x-cloak>
                    <div class="overflow-x-auto">
                    <table class="w-full text-xs mb-4 border-collapse">
                        <thead>
                            <tr class="text-left font-semibold text-gray-500 bg-gray-50 border-b border-gray-200">
                                <th class="px-3 py-2 whitespace-nowrap">{{ __('app.admin.pdfField') }}</th>
                                <th class="px-3 py-2 whitespace-nowrap">{{ __('app.admin.fillWith') }}</th>
                                <th class="px-3 py-2 whitespace-nowrap">{{ __('app.admin.options') }}</th>
                                <th class="px-3 py-2 whitespace-nowrap">{{ __('app.admin.align') }}</th>
                                <th class="px-3 py-2 whitespace-nowrap">{{ __('app.admin.sizePt') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <template x-for="(row, i) in diplomaModal.mapping" :key="i">
                                <tr class="hover:bg-gray-50">
                                    <td class="px-3 py-2 font-mono text-gray-700 whitespace-nowrap" x-text="row.pdf_field"></td>

                                    {{-- Value selector --}}
                                    <td class="px-3 py-2">
                                        <select x-model="row.system_value"
                                                class="border border-gray-300 rounded px-2 py-1 text-xs focus:outline-none focus:ring-1 focus:ring-purple-400 w-full min-w-[130px]">
                                            <option value="">{{ __('app.admin.skip') }}</option>
                                            <option value="callsign">{{ __('app.admin.callsignField') }}</option>
                                            <option value="award_no">{{ __('app.admin.awardNumber') }}</option>
                                            <option value="mode">{{ __('app.admin.modeField') }}</option>
                                            <option value="date">{{ __('app.admin.dateField') }}</option>
                                            <option value="event_callsign">{{ __('app.admin.eventCallsign') }}</option>
                                            <option value="event_name">{{ __('app.admin.eventName') }}</option>
                                            <option value="award_type">{{ __('app.admin.awardTypeField') }}</option>
                                            <option value="text">{{ __('app.admin.customText') }}</option>
                                        </select>
                                    </td>

                                    {{-- Date format / custom text --}}
                                    <td class="px-3 py-2">
                                        <select x-show="row.system_value === 'date'" x-model="row.format"
                                                class="border border-gray-300 rounded px-2 py-1 text-xs focus:outline-none focus:ring-1 focus:ring-purple-400" x-cloak>
                                            <option value="d.m.Y">24.03.2026</option>
                                            <option value="d/m/Y">24/03/2026</option>
                                            <option value="m/d/Y">03/24/2026</option>
                                            <option value="Y-m-d">2026-03-24</option>
                                            <option value="F j, Y">March 24, 2026</option>
                                            <option value="F j Y">March 24 2026</option>
                                            <option value="M j, Y">Mar 24, 2026</option>
                                            <option value="M j Y">Mar 24 2026</option>
                                            <option value="j F Y">24 March 2026</option>
                                            <option value="j M Y">24 Mar 2026</option>
                                        </select>
                                        <input x-show="row.system_value === 'text'" x-model="row.content"
                                               :placeholder="t.staticText" type="text"
                                               class="border border-gray-300 rounded px-2 py-1 text-xs w-36 focus:outline-none focus:ring-1 focus:ring-purple-400" x-cloak>
                                        <span x-show="row.system_value !== 'date' && row.system_value !== 'text'" class="text-gray-300">—</span>
                                    </td>

                                    {{-- Alignment toggle --}}
                                    <td class="px-3 py-2">
                                        <div class="inline-flex rounded border border-gray-200 overflow-hidden text-[11px] font-mono font-bold">
                                            <button type="button" @click="row.align = 'L'"
                                                    :class="(!row.align || row.align === 'L') ? 'bg-purple-600 text-white' : 'bg-white text-gray-400 hover:bg-gray-50'"
                                                    class="w-6 h-6 flex items-center justify-center transition-colors" title="Left">L</button>
                                            <button type="button" @click="row.align = 'C'"
                                                    :class="row.align === 'C' ? 'bg-purple-600 text-white' : 'bg-white text-gray-400 hover:bg-gray-50'"
                                                    class="w-6 h-6 flex items-center justify-center border-x border-gray-200 transition-colors" title="Center">C</button>
                                            <button type="button" @click="row.align = 'R'"
                                                    :class="row.align === 'R' ? 'bg-purple-600 text-white' : 'bg-white text-gray-400 hover:bg-gray-50'"
                                                    class="w-6 h-6 flex items-center justify-center transition-colors" title="Right">R</button>
                                        </div>
                                    </td>

                                    {{-- Per-field font size --}}
                                    <td class="px-3 py-2">
                                        <input type="number" x-model="row.size"
                                               placeholder="14" min="6" max="120" step="0.5"
                                               class="border border-gray-300 rounded px-2 py-1 text-xs w-20 focus:outline-none focus:ring-1 focus:ring-purple-400">
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    </div>

                    <div class="flex items-center justify-between">
                        <p class="text-xs text-gray-400">{{ __('app.admin.sizeHint') }}</p>
                        <button type="button" @click="saveDiplomaMapping()" :disabled="diplomaModal.mappingSaving"
                                class="px-4 py-2 text-sm bg-purple-600 text-white rounded hover:bg-purple-700 disabled:opacity-50 ml-4 shrink-0">
                            <span x-text="diplomaModal.mappingSaving ? t.saving : t.saveMapping"></span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="mt-5 flex justify-end border-t border-gray-100 pt-4">
                <button @click="simulateDiploma()" :disabled="diplomaModal.simulating"
                        class="px-4 py-2 rounded text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 mr-2">
                    <span x-text="diplomaModal.simulating ? t.simulating : t.simulateDiploma"></span>
                </button>
                <button @click="diplomaModal.open = false"
                        class="px-4 py-2 rounded text-sm font-medium text-gray-700 border border-gray-300 hover:bg-gray-50">
                    {{ __('app.admin.close') }}
                </button>
            </div>
        </div>
    </div>

            {{-- ── Diploma criteria modal ─────────────────────────────────────────── --}}
    <div x-show="conditionsModal.open" x-cloak
         class="fixed inset-0 bg-black/50 flex items-start justify-center z-50 p-4 overflow-y-auto"
         @click.self="conditionsModal.open = false">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-4xl my-8 p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-gray-900">
                    {{ __('app.admin.diplomaCriteriaTitle') }} — <span x-text="conditionsModal.callsign"></span>
                </h3>
                <button @click="conditionsModal.open = false" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
            </div>

            <p class="text-xs text-gray-400 mb-5">
                {{ __('app.admin.criteriaHint') }}
            </p>

            <!-- Tab navigation -->
            <div class="flex border-b border-gray-200 mb-4">
                <button type="button" 
                        @click="conditionsModal.activeTab = 'general'"
                        :class="{'border-indigo-500 text-indigo-600': conditionsModal.activeTab === 'general', 'text-gray-500 hover:text-gray-700': conditionsModal.activeTab !== 'general'}"
                        class="px-4 py-2 font-medium text-sm border-b-2 -mb-px">
                    {{ __('app.admin.generalCriteria') }}
                </button>
                <button type="button" 
                        @click="conditionsModal.activeTab = 'sameDxccSameContinent'"
                        :class="{'border-indigo-500 text-indigo-600': conditionsModal.activeTab === 'sameDxccSameContinent', 'text-gray-500 hover:text-gray-700': conditionsModal.activeTab !== 'sameDxccSameContinent'}"
                        class="px-4 py-2 font-medium text-sm border-b-2 -mb-px">
                    {{ __('app.admin.sameDxccSameContinent') }}
                </button>
                <button type="button" 
                        @click="conditionsModal.activeTab = 'sameContinentDifferentDxcc'"
                        :class="{'border-indigo-500 text-indigo-600': conditionsModal.activeTab === 'sameContinentDifferentDxcc', 'text-gray-500 hover:text-gray-700': conditionsModal.activeTab !== 'sameContinentDifferentDxcc'}"
                        class="px-4 py-2 font-medium text-sm border-b-2 -mb-px">
                    {{ __('app.admin.sameContinentDifferentDxcc') }}
                </button>
                <button type="button" 
                        @click="conditionsModal.activeTab = 'differentContinent'"
                        :class="{'border-indigo-500 text-indigo-600': conditionsModal.activeTab === 'differentContinent', 'text-gray-500 hover:text-gray-700': conditionsModal.activeTab !== 'differentContinent'}"
                        class="px-4 py-2 font-medium text-sm border-b-2 -mb-px">
                    {{ __('app.admin.differentContinent') }}
                </button>
            </div>

            <!-- Tab content -->
            <div x-show="conditionsModal.activeTab === 'general'">
                {{-- Min total QSOs --}}
                <div class="mb-5">
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.admin.minTotalQsos') }}</label>
                    <input type="number" min="0" x-model.number="conditionsModal.general.minQsos"
                           class="w-28 border border-gray-300 rounded px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400"
                           placeholder="0">
                    <p class="text-xs text-gray-400 mt-1">{{ __('app.admin.noMinimum') }}</p>
                </div>

                {{-- Per-mode minimums --}}
                <div class="mb-5">
                    <div class="flex items-center justify-between mb-2">
                        <label class="text-sm font-medium text-gray-700">{{ __('app.admin.perModeMin') }}</label>
                        <button type="button" @click="conditionsModal.general.modes.push({ mode: 'CW', min: 1 })"
                                class="text-xs text-indigo-600 hover:underline">{{ __('app.admin.addMode') }}</button>
                    </div>
                    <div class="space-y-2">
                        <template x-for="(row, i) in conditionsModal.general.modes" :key="i">
                            <div class="flex items-center gap-2">
                                <select x-model="row.mode"
                                        class="border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                    <template x-for="m in ['CW','SSB','FT8','FT4','RTTY','PSK31','AM','FM']" :key="m">
                                        <option :value="m" :selected="row.mode === m" x-text="m"></option>
                                    </template>
                                </select>
                                <span class="text-xs text-gray-500">≥</span>
                                <input type="number" min="1" x-model.number="row.min"
                                       class="w-20 border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                <span class="text-xs text-gray-500">{{ __('app.admin.qsosLabel') }}</span>
                                <button type="button" @click="conditionsModal.general.modes.splice(i, 1)"
                                        class="text-red-400 hover:text-red-600 text-sm">✕</button>
                            </div>
                        </template>
                        <p x-show="conditionsModal.general.modes.length === 0" class="text-xs text-gray-400">{{ __('app.admin.noPerMode') }}</p>
                    </div>
                </div>

                {{-- Per-band/mode minimums --}}
                <div class="mb-5">
                    <div class="flex items-center justify-between mb-2">
                        <label class="text-sm font-medium text-gray-700">{{ __('app.admin.perBandModeMin') }}</label>
                        <button type="button" @click="conditionsModal.general.bands.push({ band: '20m', mode: 'SSB', min: 1 })"
                                class="text-xs text-indigo-600 hover:underline">{{ __('app.admin.addBandMode') }}</button>
                    </div>
                    <div class="space-y-2">
                        <template x-for="(row, i) in conditionsModal.general.bands" :key="i">
                            <div class="flex items-center gap-2 flex-wrap">
                                <select x-model="row.band"
                                        class="border border-gray-300 rounded px-2 py-1.5 text-sm font-mono focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                    <template x-for="b in ['160m','80m','60m','40m','30m','20m','17m','15m','12m','10m','6m','2m','70cm','13cm']" :key="b">
                                        <option :value="b" :selected="row.band === b" x-text="b"></option>
                                    </template>
                                </select>
                                <select x-model="row.mode"
                                        class="border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                    <template x-for="m in ['CW','SSB','FT8','FT4','RTTY','PSK31','AM','FM']" :key="m">
                                        <option :value="m" :selected="row.mode === m" x-text="m"></option>
                                    </template>
                                </select>
                                <span class="text-xs text-gray-500">≥</span>
                                <input type="number" min="1" x-model.number="row.min"
                                       class="w-20 border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                <span class="text-xs text-gray-500">{{ __('app.admin.qsosLabel') }}</span>
                                <button type="button" @click="conditionsModal.general.bands.splice(i, 1)"
                                        class="text-red-400 hover:text-red-600 text-sm">✕</button>
                            </div>
                        </template>
                        <p x-show="conditionsModal.general.bands.length === 0" class="text-xs text-gray-400">{{ __('app.admin.noPerBandMode') }}</p>
                    </div>
                </div>

                {{-- Counting rules --}}
                <div class="mb-5">
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.admin.maxPerBandMode') }}</label>
                    <input type="number" min="0" x-model.number="conditionsModal.general.maxPerBandMode"
                           class="w-28 border border-gray-300 rounded px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400"
                           placeholder="0">
                    <p class="text-xs text-gray-400 mt-1">{{ __('app.admin.unlimited') }}</p>
                </div>
            </div>

            <div x-show="conditionsModal.activeTab === 'sameDxccSameContinent'">
                <div class="mb-4 flex items-center">
                    <input type="checkbox" id="enableSameDxccSameContinent" x-model="conditionsModal.sameDxccSameContinent.enabled" class="mr-2">
                    <label for="enableSameDxccSameContinent" class="text-sm font-medium text-gray-700">{{ __('app.admin.enableCriteria') }}</label>
                </div>
                
                <div x-show="conditionsModal.sameDxccSameContinent.enabled">
                    {{-- Min total QSOs --}}
                    <div class="mb-5">
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.admin.minTotalQsos') }}</label>
                        <input type="number" min="0" x-model.number="conditionsModal.sameDxccSameContinent.minQsos"
                               class="w-28 border border-gray-300 rounded px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400"
                               placeholder="0">
                        <p class="text-xs text-gray-400 mt-1">{{ __('app.admin.noMinimum') }}</p>
                    </div>

                    {{-- Per-mode minimums --}}
                    <div class="mb-5">
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-sm font-medium text-gray-700">{{ __('app.admin.perModeMin') }}</label>
                            <button type="button" @click="conditionsModal.sameDxccSameContinent.modes.push({ mode: 'CW', min: 1 })"
                                    class="text-xs text-indigo-600 hover:underline">{{ __('app.admin.addMode') }}</button>
                        </div>
                        <div class="space-y-2">
                            <template x-for="(row, i) in conditionsModal.sameDxccSameContinent.modes" :key="i">
                                <div class="flex items-center gap-2">
                                    <select x-model="row.mode"
                                            class="border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                        <template x-for="m in ['CW','SSB','FT8','FT4','RTTY','PSK31','AM','FM']" :key="m">
                                            <option :value="m" :selected="row.mode === m" x-text="m"></option>
                                        </template>
                                    </select>
                                    <span class="text-xs text-gray-500">≥</span>
                                    <input type="number" min="1" x-model.number="row.min"
                                           class="w-20 border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                    <span class="text-xs text-gray-500">{{ __('app.admin.qsosLabel') }}</span>
                                    <button type="button" @click="conditionsModal.sameDxccSameContinent.modes.splice(i, 1)"
                                            class="text-red-400 hover:text-red-600 text-sm">✕</button>
                                </div>
                            </template>
                            <p x-show="conditionsModal.sameDxccSameContinent.modes.length === 0" class="text-xs text-gray-400">{{ __('app.admin.noPerMode') }}</p>
                        </div>
                    </div>

                    {{-- Per-band/mode minimums --}}
                    <div class="mb-5">
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-sm font-medium text-gray-700">{{ __('app.admin.perBandModeMin') }}</label>
                            <button type="button" @click="conditionsModal.sameDxccSameContinent.bands.push({ band: '20m', mode: 'SSB', min: 1 })"
                                    class="text-xs text-indigo-600 hover:underline">{{ __('app.admin.addBandMode') }}</button>
                        </div>
                        <div class="space-y-2">
                            <template x-for="(row, i) in conditionsModal.sameDxccSameContinent.bands" :key="i">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <select x-model="row.band"
                                            class="border border-gray-300 rounded px-2 py-1.5 text-sm font-mono focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                        <template x-for="b in ['160m','80m','60m','40m','30m','20m','17m','15m','12m','10m','6m','2m','70cm','13cm']" :key="b">
                                            <option :value="b" :selected="row.band === b" x-text="b"></option>
                                        </template>
                                    </select>
                                    <select x-model="row.mode"
                                            class="border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                        <template x-for="m in ['CW','SSB','FT8','FT4','RTTY','PSK31','AM','FM']" :key="m">
                                            <option :value="m" :selected="row.mode === m" x-text="m"></option>
                                        </template>
                                    </select>
                                    <span class="text-xs text-gray-500">≥</span>
                                    <input type="number" min="1" x-model.number="row.min"
                                           class="w-20 border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                    <span class="text-xs text-gray-500">{{ __('app.admin.qsosLabel') }}</span>
                                    <button type="button" @click="conditionsModal.sameDxccSameContinent.bands.splice(i, 1)"
                                            class="text-red-400 hover:text-red-600 text-sm">✕</button>
                                </div>
                            </template>
                            <p x-show="conditionsModal.sameDxccSameContinent.bands.length === 0" class="text-xs text-gray-400">{{ __('app.admin.noPerBandMode') }}</p>
                        </div>
                    </div>

                    {{-- Counting rules --}}
                    <div class="mb-5">
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.admin.maxPerBandMode') }}</label>
                        <input type="number" min="0" x-model.number="conditionsModal.sameDxccSameContinent.maxPerBandMode"
                               class="w-28 border border-gray-300 rounded px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400"
                               placeholder="0">
                        <p class="text-xs text-gray-400 mt-1">{{ __('app.admin.unlimited') }}</p>
                    </div>
                </div>
            </div>

            <div x-show="conditionsModal.activeTab === 'sameContinentDifferentDxcc'">
                <div class="mb-4 flex items-center">
                    <input type="checkbox" id="enableSameContinentDifferentDxcc" x-model="conditionsModal.sameContinentDifferentDxcc.enabled" class="mr-2">
                    <label for="enableSameContinentDifferentDxcc" class="text-sm font-medium text-gray-700">{{ __('app.admin.enableCriteria') }}</label>
                </div>
                
                <div x-show="conditionsModal.sameContinentDifferentDxcc.enabled">
                    {{-- Min total QSOs --}}
                    <div class="mb-5">
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.admin.minTotalQsos') }}</label>
                        <input type="number" min="0" x-model.number="conditionsModal.sameContinentDifferentDxcc.minQsos"
                               class="w-28 border border-gray-300 rounded px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400"
                               placeholder="0">
                        <p class="text-xs text-gray-400 mt-1">{{ __('app.admin.noMinimum') }}</p>
                    </div>

                    {{-- Per-mode minimums --}}
                    <div class="mb-5">
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-sm font-medium text-gray-700">{{ __('app.admin.perModeMin') }}</label>
                            <button type="button" @click="conditionsModal.sameContinentDifferentDxcc.modes.push({ mode: 'CW', min: 1 })"
                                    class="text-xs text-indigo-600 hover:underline">{{ __('app.admin.addMode') }}</button>
                        </div>
                        <div class="space-y-2">
                            <template x-for="(row, i) in conditionsModal.sameContinentDifferentDxcc.modes" :key="i">
                                <div class="flex items-center gap-2">
                                    <select x-model="row.mode"
                                            class="border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                        <template x-for="m in ['CW','SSB','FT8','FT4','RTTY','PSK31','AM','FM']" :key="m">
                                            <option :value="m" :selected="row.mode === m" x-text="m"></option>
                                        </template>
                                    </select>
                                    <span class="text-xs text-gray-500">≥</span>
                                    <input type="number" min="1" x-model.number="row.min"
                                           class="w-20 border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                    <span class="text-xs text-gray-500">{{ __('app.admin.qsosLabel') }}</span>
                                    <button type="button" @click="conditionsModal.sameContinentDifferentDxcc.modes.splice(i, 1)"
                                            class="text-red-400 hover:text-red-600 text-sm">✕</button>
                                </div>
                            </template>
                            <p x-show="conditionsModal.sameContinentDifferentDxcc.modes.length === 0" class="text-xs text-gray-400">{{ __('app.admin.noPerMode') }}</p>
                        </div>
                    </div>

                    {{-- Per-band/mode minimums --}}
                    <div class="mb-5">
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-sm font-medium text-gray-700">{{ __('app.admin.perBandModeMin') }}</label>
                            <button type="button" @click="conditionsModal.sameContinentDifferentDxcc.bands.push({ band: '20m', mode: 'SSB', min: 1 })"
                                    class="text-xs text-indigo-600 hover:underline">{{ __('app.admin.addBandMode') }}</button>
                        </div>
                        <div class="space-y-2">
                            <template x-for="(row, i) in conditionsModal.sameContinentDifferentDxcc.bands" :key="i">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <select x-model="row.band"
                                            class="border border-gray-300 rounded px-2 py-1.5 text-sm font-mono focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                        <template x-for="b in ['160m','80m','60m','40m','30m','20m','17m','15m','12m','10m','6m','2m','70cm','13cm']" :key="b">
                                            <option :value="b" :selected="row.band === b" x-text="b"></option>
                                        </template>
                                    </select>
                                    <select x-model="row.mode"
                                            class="border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                        <template x-for="m in ['CW','SSB','FT8','FT4','RTTY','PSK31','AM','FM']" :key="m">
                                            <option :value="m" :selected="row.mode === m" x-text="m"></option>
                                        </template>
                                    </select>
                                    <span class="text-xs text-gray-500">≥</span>
                                    <input type="number" min="1" x-model.number="row.min"
                                           class="w-20 border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                    <span class="text-xs text-gray-500">{{ __('app.admin.qsosLabel') }}</span>
                                    <button type="button" @click="conditionsModal.sameContinentDifferentDxcc.bands.splice(i, 1)"
                                            class="text-red-400 hover:text-red-600 text-sm">✕</button>
                                </div>
                            </template>
                            <p x-show="conditionsModal.sameContinentDifferentDxcc.bands.length === 0" class="text-xs text-gray-400">{{ __('app.admin.noPerBandMode') }}</p>
                        </div>
                    </div>

                    {{-- Counting rules --}}
                    <div class="mb-5">
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.admin.maxPerBandMode') }}</label>
                        <input type="number" min="0" x-model.number="conditionsModal.sameContinentDifferentDxcc.maxPerBandMode"
                               class="w-28 border border-gray-300 rounded px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400"
                               placeholder="0">
                        <p class="text-xs text-gray-400 mt-1">{{ __('app.admin.unlimited') }}</p>
                    </div>
                </div>
            </div>

            <div x-show="conditionsModal.activeTab === 'differentContinent'">
                <div class="mb-4 flex items-center">
                    <input type="checkbox" id="enableDifferentContinent" x-model="conditionsModal.differentContinent.enabled" class="mr-2">
                    <label for="enableDifferentContinent" class="text-sm font-medium text-gray-700">{{ __('app.admin.enableCriteria') }}</label>
                </div>
                
                <div x-show="conditionsModal.differentContinent.enabled">
                    {{-- Min total QSOs --}}
                    <div class="mb-5">
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.admin.minTotalQsos') }}</label>
                        <input type="number" min="0" x-model.number="conditionsModal.differentContinent.minQsos"
                               class="w-28 border border-gray-300 rounded px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400"
                               placeholder="0">
                        <p class="text-xs text-gray-400 mt-1">{{ __('app.admin.noMinimum') }}</p>
                    </div>

                    {{-- Per-mode minimums --}}
                    <div class="mb-5">
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-sm font-medium text-gray-700">{{ __('app.admin.perModeMin') }}</label>
                            <button type="button" @click="conditionsModal.differentContinent.modes.push({ mode: 'CW', min: 1 })"
                                    class="text-xs text-indigo-600 hover:underline">{{ __('app.admin.addMode') }}</button>
                        </div>
                        <div class="space-y-2">
                            <template x-for="(row, i) in conditionsModal.differentContinent.modes" :key="i">
                                <div class="flex items-center gap-2">
                                    <select x-model="row.mode"
                                            class="border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                        <template x-for="m in ['CW','SSB','FT8','FT4','RTTY','PSK31','AM','FM']" :key="m">
                                            <option :value="m" :selected="row.mode === m" x-text="m"></option>
                                        </template>
                                    </select>
                                    <span class="text-xs text-gray-500">≥</span>
                                    <input type="number" min="1" x-model.number="row.min"
                                           class="w-20 border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                    <span class="text-xs text-gray-500">{{ __('app.admin.qsosLabel') }}</span>
                                    <button type="button" @click="conditionsModal.differentContinent.modes.splice(i, 1)"
                                            class="text-red-400 hover:text-red-600 text-sm">✕</button>
                                </div>
                            </template>
                            <p x-show="conditionsModal.differentContinent.modes.length === 0" class="text-xs text-gray-400">{{ __('app.admin.noPerMode') }}</p>
                        </div>
                    </div>

                    {{-- Per-band/mode minimums --}}
                    <div class="mb-5">
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-sm font-medium text-gray-700">{{ __('app.admin.perBandModeMin') }}</label>
                            <button type="button" @click="conditionsModal.differentContinent.bands.push({ band: '20m', mode: 'SSB', min: 1 })"
                                    class="text-xs text-indigo-600 hover:underline">{{ __('app.admin.addBandMode') }}</button>
                        </div>
                        <div class="space-y-2">
                            <template x-for="(row, i) in conditionsModal.differentContinent.bands" :key="i">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <select x-model="row.band"
                                            class="border border-gray-300 rounded px-2 py-1.5 text-sm font-mono focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                        <template x-for="b in ['160m','80m','60m','40m','30m','20m','17m','15m','12m','10m','6m','2m','70cm','13cm']" :key="b">
                                            <option :value="b" :selected="row.band === b" x-text="b"></option>
                                        </template>
                                    </select>
                                    <select x-model="row.mode"
                                            class="border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                        <template x-for="m in ['CW','SSB','FT8','FT4','RTTY','PSK31','AM','FM']" :key="m">
                                            <option :value="m" :selected="row.mode === m" x-text="m"></option>
                                        </template>
                                    </select>
                                    <span class="text-xs text-gray-500">≥</span>
                                    <input type="number" min="1" x-model.number="row.min"
                                           class="w-20 border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                    <span class="text-xs text-gray-500">{{ __('app.admin.qsosLabel') }}</span>
                                    <button type="button" @click="conditionsModal.differentContinent.bands.splice(i, 1)"
                                            class="text-red-400 hover:text-red-600 text-sm">✕</button>
                                </div>
                            </template>
                            <p x-show="conditionsModal.differentContinent.bands.length === 0" class="text-xs text-gray-400">{{ __('app.admin.noPerBandMode') }}</p>
                        </div>
                    </div>

                    {{-- Counting rules --}}
                    <div class="mb-5">
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.admin.maxPerBandMode') }}</label>
                        <input type="number" min="0" x-model.number="conditionsModal.differentContinent.maxPerBandMode"
                               class="w-28 border border-gray-300 rounded px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-indigo-400"
                               placeholder="0">
                        <p class="text-xs text-gray-400 mt-1">{{ __('app.admin.unlimited') }}</p>
                    </div>
                </div>
            </div>

            <p x-show="conditionsModal.error" x-text="conditionsModal.error" class="mb-3 text-sm text-red-600"></p>

            <div class="flex items-center justify-end gap-2 mt-4 pt-4 border-t border-gray-100">
                <button type="button" @click="conditionsModal.open = false"
                        class="px-4 py-2 text-sm border border-gray-300 rounded hover:bg-gray-50">{{ __('app.admin.cancel') }}</button>
                <button type="button" @click="saveConditions()" :disabled="conditionsModal.saving"
                        class="px-4 py-2 text-sm bg-indigo-600 text-white rounded hover:bg-indigo-700 disabled:opacity-50">
                    <span x-text="conditionsModal.saving ? t.saving : t.save"></span>
                </button>
            </div>
        </div>
    </div>

    {{-- ── Band/Mode restriction modal ──────────────────────────────────────── --}}
    <div x-show="bandModeModal.open" x-cloak
         class="fixed inset-0 bg-black/50 flex items-start justify-center z-50 p-4 overflow-y-auto"
         @click.self="bandModeModal.open = false">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-3xl my-8 p-6">
            <div class="flex items-center justify-between mb-2">
                <h3 class="text-lg font-semibold text-gray-900">
                    {{ __('app.admin.bandModeTitle') }} — <span x-text="bandModeModal.callsign"></span>
                </h3>
                <button @click="bandModeModal.open = false" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
            </div>
            <p class="text-xs text-gray-400 mb-4">
                {!! __('app.admin.bandModeHint') !!}
            </p>

            {{-- Convenience buttons --}}
            <div class="flex gap-2 mb-4">
                <button type="button" @click="bandModeModal.bands.forEach(b => bandModeModal.modes.forEach(m => bandModeModal.matrix[b][m] = true))"
                        class="text-xs border border-gray-300 rounded px-2 py-1 hover:bg-gray-50">{{ __('app.admin.checkAll') }}</button>
                <button type="button" @click="bandModeModal.bands.forEach(b => bandModeModal.modes.forEach(m => bandModeModal.matrix[b][m] = false))"
                        class="text-xs border border-gray-300 rounded px-2 py-1 hover:bg-gray-50">{{ __('app.admin.clearAll') }}</button>
            </div>

            {{-- Matrix --}}
            <div class="overflow-x-auto rounded border border-gray-200 mb-5">
                <table class="text-xs w-full">
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr>
                            <th class="px-3 py-2 text-left font-semibold text-gray-500 w-16">{{ __('app.admin.band') }}</th>
                            <template x-for="mode in bandModeModal.modes" :key="mode">
                                <th class="px-2 py-2 text-center font-semibold text-gray-500 w-14" x-text="mode"></th>
                            </template>
                            <th class="px-3 py-2 text-left font-semibold text-gray-500">{{ __('app.admin.quickSelect') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="band in bandModeModal.bands" :key="band">
                            <tr class="hover:bg-gray-50">
                                <td class="px-3 py-2 font-mono font-semibold text-gray-700 uppercase" x-text="band"></td>
                                <template x-for="mode in bandModeModal.modes" :key="mode">
                                    <td class="px-2 py-2 text-center">
                                        <input type="checkbox"
                                               :checked="bandModeModal.matrix[band] && bandModeModal.matrix[band][mode]"
                                               @change="bandModeModal.matrix[band][mode] = $event.target.checked"
                                               class="rounded border-gray-300 text-teal-600 cursor-pointer">
                                    </td>
                                </template>
                                <td class="px-3 py-2 space-x-2 whitespace-nowrap">
                                    <button type="button"
                                            @click="bandModeModal.modes.forEach(m => bandModeModal.matrix[band][m] = true)"
                                            class="text-teal-600 hover:underline">{{ __('app.admin.all') }}</button>
                                    <span class="text-gray-300">|</span>
                                    <button type="button"
                                            @click="bandModeModal.modes.forEach(m => bandModeModal.matrix[band][m] = false)"
                                            class="text-gray-400 hover:underline">{{ __('app.admin.none') }}</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="flex items-center justify-between">
                <p x-show="bandModeModal.error" x-text="bandModeModal.error" class="text-sm text-red-600"></p>
                <div class="flex gap-2 ml-auto">
                    <button type="button" @click="bandModeModal.open = false"
                            class="px-4 py-2 text-sm border border-gray-300 rounded hover:bg-gray-50">{{ __('app.admin.cancel') }}</button>
                    <button type="button" @click="saveBandMode()" :disabled="bandModeModal.saving"
                            class="px-4 py-2 text-sm bg-teal-600 text-white rounded hover:bg-teal-700 disabled:opacity-50">
                        <span x-text="bandModeModal.saving ? t.saving : t.save"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ── Uploaders modal ───────────────────────────────────────────────────── --}}
    <div x-show="uploadersModal.open" x-cloak
         class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4"
         @click.self="uploadersModal.open = false">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-gray-900">
                    {{ __('app.admin.uploadersTitle') }} — <span x-text="uploadersModal.callsign"></span>
                </h3>
                <button @click="uploadersModal.open = false" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
            </div>

            <ul class="divide-y divide-gray-100 mb-4 max-h-64 overflow-y-auto">
                <template x-if="uploadersModal.list.length === 0">
                    <li class="py-3 text-sm text-gray-400 text-center">{{ __('app.admin.noUploaders') }}</li>
                </template>
                <template x-for="u in uploadersModal.list" :key="u.id">
                    <li class="py-2 flex items-center justify-between text-sm">
                        <span class="font-mono font-bold text-gray-800" x-text="u.callsign"></span>
                        <button @click="removeUploader(u)"
                                class="text-red-600 hover:underline text-xs">{{ __('app.admin.remove') }}</button>
                    </li>
                </template>
            </ul>

            <form @submit.prevent="addUploader" class="flex gap-2">
                <div class="relative flex-1" @click.outside="uploadersModal.suggestions = []">
                    <input x-model="uploadersModal.newCallsign"
                           @input="uploadersModal.newCallsign = $event.target.value.toUpperCase()"
                           @input.debounce.300ms="searchUploaderCallsigns()"
                           @keydown.escape="uploadersModal.suggestions = []"
                           @keydown.arrow-down.prevent="$refs.suggestions?.children[0]?.focus()"
                           type="text" placeholder="{{ __('app.admin.callsign') }}"
                           autocomplete="off"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <ul x-ref="suggestions"
                        x-show="uploadersModal.suggestions.length > 0"
                        class="absolute z-20 left-0 right-0 mt-1 bg-white border border-gray-200 rounded shadow-lg max-h-48 overflow-y-auto">
                        <template x-for="s in uploadersModal.suggestions" :key="s">
                            <li @click="selectUploader(s)"
                                @keydown.enter.prevent="selectUploader(s)"
                                @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()"
                                @keydown.arrow-up.prevent="$el.previousElementSibling?.focus() ?? $refs.suggestions.previousElementSibling?.focus()"
                                tabindex="0"
                                class="px-3 py-2 text-sm font-mono cursor-pointer hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none"
                                x-text="s">
                            </li>
                        </template>
                    </ul>
                </div>
                <button type="submit" :disabled="uploadersModal.saving"
                        class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700 disabled:opacity-50">
                    <span x-text="uploadersModal.saving ? t.adding : t.add"></span>
                </button>
            </form>
            <p x-show="uploadersModal.error" x-text="uploadersModal.error" class="mt-2 text-sm text-red-600"></p>
        </div>
    </div>

    {{-- ── Rejected QSOs tab ─────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'rejected'" x-cloak x-init="$watch('activeTab', v => { if (v === 'rejected') loadRejected(); })">
        <div class="space-y-4">

            {{-- Filters --}}
            <div class="flex flex-wrap gap-3 items-end">
                <div>
                    <label class="block text-[10px] font-semibold text-gray-400 uppercase mb-1">Event</label>
                    <select x-model="rejectedFilter.event_id" @change="rejectedPage = 1; loadRejected()"
                            class="border border-gray-300 rounded px-2 py-1.5 text-sm">
                        <option value="">All events</option>
                        @foreach($events as $ev)
                        <option value="{{ $ev->id }}">{{ $ev->callsign }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-semibold text-gray-400 uppercase mb-1">Operator</label>
                    <select x-model="rejectedFilter.user_id" @change="rejectedPage = 1; loadRejected()"
                            class="border border-gray-300 rounded px-2 py-1.5 text-sm">
                        <option value="">All operators</option>
                        @foreach($users as $u)
                            @if($u->callsign())
                            <option value="{{ $u->id }}">{{ $u->callsign() }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-semibold text-gray-400 uppercase mb-1">Date from</label>
                    <input type="date" x-model="rejectedFilter.date_from" @change="rejectedPage = 1; loadRejected()"
                           class="border border-gray-300 rounded px-2 py-1.5 text-sm">
                </div>
                <div>
                    <label class="block text-[10px] font-semibold text-gray-400 uppercase mb-1">Date to</label>
                    <input type="date" x-model="rejectedFilter.date_to" @change="rejectedPage = 1; loadRejected()"
                           class="border border-gray-300 rounded px-2 py-1.5 text-sm">
                </div>
                <div>
                    <label class="block text-[10px] font-semibold text-gray-400 uppercase mb-1">Status</label>
                    <select x-model="rejectedFilter.status" @change="rejectedPage = 1; loadRejected()"
                            class="border border-gray-300 rounded px-2 py-1.5 text-sm">
                        <option value="">All</option>
                        <option value="VALID">VALID only</option>
                        <option value="NOT_VALID">NOT_VALID only</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-semibold text-gray-400 uppercase mb-1">Reason</label>
                    <select x-model="rejectedFilter.reason" @change="rejectedPage = 1; loadRejected()"
                            class="border border-gray-300 rounded px-2 py-1.5 text-sm">
                        <option value="">All reasons</option>
                        <option value="VALID_qso_no_timeslot_no_conflict">No timeslot</option>
                        <option value="VALID_qso_session_wrong_band_mode">Wrong band/mode</option>
                        <option value="INVALID_qso_conflict_timeslot_another_operator">Slot conflict</option>
                    </select>
                </div>
            </div>

            {{-- Bulk action bar --}}
            <div x-show="rejectedSelected.length > 0" x-cloak
                 class="flex items-center gap-3 bg-indigo-50 border border-indigo-200 rounded-lg px-4 py-2">
                <span class="text-sm font-semibold text-indigo-700" x-text="rejectedSelected.length + ' selected'"></span>
                <button @click="rejectedValidate()"
                        class="px-3 py-1 bg-green-600 text-white text-xs font-bold rounded hover:bg-green-700">
                    Validate
                </button>
                <button @click="rejectedDelete()"
                        class="px-3 py-1 bg-red-600 text-white text-xs font-bold rounded hover:bg-red-700">
                    Delete
                </button>
            </div>

            {{-- Table --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div x-show="rejectedLoading" class="p-8 text-center text-gray-400">Loading...</div>
                <div x-show="!rejectedLoading && rejectedData.data.length === 0" class="p-8 text-center text-gray-400">
                    No rejected QSOs found.
                </div>
                <table x-show="!rejectedLoading && rejectedData.data.length > 0" class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-[10px] uppercase tracking-wider font-bold text-gray-500">
                            <th class="px-3 py-2 w-8">
                                <input type="checkbox" :checked="rejectedAllChecked" @change="toggleAllRejected()"
                                       class="rounded border-gray-300 text-indigo-600">
                            </th>
                            <th class="px-3 py-2">Call</th>
                            <th class="px-3 py-2">Band</th>
                            <th class="px-3 py-2">Mode</th>
                            <th class="px-3 py-2">Date / Time</th>
                            <th class="px-3 py-2">Event</th>
                            <th class="px-3 py-2">Operator</th>
                            <th class="px-3 py-2">Status</th>
                            <th class="px-3 py-2">Reason</th>
                            <th class="px-3 py-2">Comment</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="rq in rejectedData.data" :key="rq.id">
                            <tr class="hover:bg-gray-50">
                                <td class="px-3 py-2">
                                    <input type="checkbox" :value="rq.id"
                                           x-model.number="rejectedSelected"
                                           class="rounded border-gray-300 text-indigo-600">
                                </td>
                                <td class="px-3 py-2 font-mono font-bold" x-text="rq.call"></td>
                                <td class="px-3 py-2 font-mono" x-text="rq.band ? rq.band.toUpperCase() : '-'"></td>
                                <td class="px-3 py-2" x-text="rq.mode || '-'"></td>
                                <td class="px-3 py-2 font-mono text-xs" x-text="rq.qso_date ? rq.qso_date.replace('T', ' ').substring(0, 16) : '-'"></td>
                                <td class="px-3 py-2 font-mono text-xs" x-text="rq.event?.callsign || '-'"></td>
                                <td class="px-3 py-2 font-mono text-xs" x-text="rq.user?.profile?.callsign || '-'"></td>
                                <td class="px-3 py-2">
                                    <span :class="rq.status === 'VALID'
                                            ? 'bg-green-100 text-green-700'
                                            : rq.status === 'NOT_VALID'
                                                ? 'bg-red-100 text-red-700'
                                                : 'bg-gray-100 text-gray-500'"
                                          class="px-2 py-0.5 text-[10px] font-bold uppercase rounded-full"
                                          x-text="rq.status || '—'"></span>
                                </td>
                                <td class="px-3 py-2">
                                    <span class="px-2 py-0.5 bg-yellow-100 text-yellow-700 text-[10px] font-bold uppercase rounded-full"
                                          x-text="reasonLabel(rq.reason)"></span>
                                </td>
                                <td class="px-3 py-2 text-xs text-gray-600" x-text="rq.comment || '—'"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
                {{-- Pagination --}}
                <div x-show="rejectedData.last_page > 1" class="px-4 py-3 bg-gray-50 border-t border-gray-100 flex items-center justify-between text-sm text-gray-600">
                    <span>Page <span x-text="rejectedData.current_page"></span> of <span x-text="rejectedData.last_page"></span> &mdash; <span x-text="rejectedData.total"></span> total</span>
                    <div class="flex gap-2">
                        <button @click="rejectedPage--; loadRejected()" :disabled="rejectedData.current_page <= 1"
                                class="px-3 py-1 border border-gray-300 rounded hover:bg-gray-100 disabled:opacity-40">Prev</button>
                        <button @click="rejectedPage++; loadRejected()" :disabled="rejectedData.current_page >= rejectedData.last_page"
                                class="px-3 py-1 border border-gray-300 rounded hover:bg-gray-100 disabled:opacity-40">Next</button>
                    </div>
                </div>
            </div>
        </div>
    </div>


    {{-- ── Admin upload modal ────────────────────────────────────────────────── --}}
    <div x-show="uploadModal.open" x-cloak
         class="fixed inset-0 bg-black/50 flex items-start justify-center z-50 p-4 overflow-y-auto"
         @click.self="uploadModal.open = false">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-lg my-8 p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-gray-900">{{ __('app.admin.uploadOnBehalf') }}</h3>
                <button @click="uploadModal.open = false" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
            </div>

            <div class="space-y-4">
                {{-- Event selector --}}
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.selectEventLabel') }} <span class="text-red-500">*</span></label>
                    <select x-model="uploadModal.eventId"
                            class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <option value="">{{ __('app.admin.chooseEvent') }}</option>
                        @foreach($events as $event)
                        <option value="{{ $event->id }}">{{ $event->callsign }} ({{ $event->name }})</option>
                        @endforeach
                    </select>
                </div>

                {{-- Operator selector --}}
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.selectOperator') }} <span class="text-red-500">*</span></label>
                    <select x-model="uploadModal.userId"
                            class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <option value="">{{ __('app.admin.chooseOperator') }}</option>
                        @foreach($users as $u)
                            @if($u->callsign())
                            <option value="{{ $u->id }}">{{ $u->callsign() }} ({{ $u->name }})</option>
                            @endif
                        @endforeach
                    </select>
                </div>

                {{-- File picker --}}
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.adifFile') }} <span class="text-red-500">*</span></label>
                    <input type="file" accept=".adi,.adif" x-ref="adminUploadFile"
                           class="w-full text-sm text-gray-600 file:mr-2 file:py-1 file:px-3 file:border file:border-gray-300 file:rounded file:text-xs file:bg-white file:text-gray-700 hover:file:bg-gray-50">
                    <p class="mt-1 text-xs text-gray-400">{{ __('app.admin.maxSize') }}</p>
                </div>



                {{-- Error message --}}
                <p x-show="uploadModal.error" x-text="uploadModal.error" class="text-sm text-red-600" x-cloak></p>

                {{-- Success message --}}
                <template x-if="uploadModal.result">
                    <div class="bg-green-50 border border-green-200 rounded p-4 text-sm text-green-800">
                        <p class="font-bold mb-1">✓ {{ __('app.admin.success') }}</p>
                        <p x-text="`${uploadModal.result.imported} ${t.qsosImported} ${uploadModal.result.operator_callsign}.`"></p>
                        <p x-show="uploadModal.result.filtered_out > 0" x-text="`${uploadModal.result.filtered_out} ${t.qsosFiltered}`"></p>
                        <p x-show="uploadModal.result.duplicates > 0" x-text="`${uploadModal.result.duplicates} ${t.duplicatesSkipped}`"></p>
                    </div>
                </template>

                {{-- Submit button --}}
                <div class="pt-4 flex justify-end gap-3">
                    <button @click="uploadModal.open = false"
                            class="px-4 py-2 rounded text-sm font-medium text-gray-700 border border-gray-300 hover:bg-gray-50">
                        Close
                    </button>
                    <button @click="submitAdminUpload()" :disabled="uploadModal.saving"
                            class="bg-indigo-600 text-white px-5 py-2 rounded text-sm font-semibold hover:bg-indigo-700 disabled:opacity-50">
                        <span x-text="uploadModal.saving ? t.uploading : t.uploadLog"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>


    {{-- ── Statistics tab ─────────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'stats'" x-cloak>
        <div class="space-y-6">
            <div class="flex items-center gap-3 flex-wrap">
                <h2 class="text-lg font-semibold text-gray-800">{{ __('app.admin.bandModeStats') }}</h2>
                <div class="flex items-center gap-2">
                    <label class="text-sm font-medium text-gray-700">{{ __('app.admin.event') }}</label>
                    <select x-model="statsEventId" @change="loadStats()" class="border border-gray-300 rounded px-3 py-1.5 text-sm">
                        <option value="">{{ __('app.admin.allEvents') }}</option>
                        @foreach ($events as $event)
                        <option value="{{ $event->id }}">{{ $event->callsign }} ({{ $event->slug }})</option>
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

                {{-- Hourly distribution (UTC) — vertical bar chart --}}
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

    {{-- ── Logbook tab ────────────────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'logbook'" x-cloak>
        <div class="bg-white border border-gray-200 rounded-lg p-6 mb-6">
            <div class="flex flex-wrap gap-3 items-end">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Event</label>
                    <select x-model="adminLogbook.eventId" @change="adminLogbook.page = 1; loadAdminLogbook()"
                            class="border border-gray-300 rounded px-2 py-2 text-sm w-28">
                        <option value="">All events</option>
                        @foreach($events as $event)
                        <option value="{{ $event->id }}">{{ $event->callsign }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Operator</label>
                    <select x-model="adminLogbook.userId" @change="adminLogbook.page = 1; loadAdminLogbook()"
                            class="border border-gray-300 rounded px-2 py-2 text-sm w-28">
                        <option value="">All operators</option>
                        @foreach($users as $user)
                            @if($user->callsign())
                            <option value="{{ $user->id }}">{{ $user->callsign() }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">DX / SWL Call</label>
                    <input type="text" x-model="adminLogbook.call"
                           @input="adminLogbook.page = 1; loadAdminLogbook()"
                           placeholder="HB9…"
                           class="border border-gray-300 rounded px-2 py-2 text-sm w-24 uppercase">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Date from</label>
                    <input type="date" x-model="adminLogbook.dateFrom" @change="adminLogbook.page = 1; loadAdminLogbook()"
                           class="border border-gray-300 rounded px-2 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Date to</label>
                    <input type="date" x-model="adminLogbook.dateTo" @change="adminLogbook.page = 1; loadAdminLogbook()"
                           class="border border-gray-300 rounded px-2 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Band</label>
                    <select x-model="adminLogbook.band" @change="adminLogbook.page = 1; loadAdminLogbook()"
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
                    <select x-model="adminLogbook.mode" @change="adminLogbook.page = 1; loadAdminLogbook()"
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
                <div class="relative" @click.outside="adminLogbook.dxccOpen = false">
                    <label class="block text-xs font-medium text-gray-700 mb-1">DXCC Country</label>
                    <div class="relative">
                        <input type="text"
                               x-model="adminLogbook.dxccQuery"
                               @focus="filterDxccSuggestions()"
                               @input="filterDxccSuggestions()"
                               @keydown.escape="adminLogbook.dxccOpen = false"
                               placeholder="Country…"
                               class="border border-gray-300 rounded px-2 py-2 text-sm pr-6 w-32">
                        <button x-show="adminLogbook.dxccNumber" @click="clearDxcc()"
                                class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-700 leading-none">&#x2715;</button>
                    </div>
                    <ul x-show="adminLogbook.dxccOpen && adminLogbook.dxccSuggestions.length > 0"
                        class="absolute z-50 bg-white border border-gray-200 rounded shadow-md mt-1 max-h-48 overflow-y-auto w-48 text-sm">
                        <template x-for="entity in adminLogbook.dxccSuggestions" :key="entity.dxcc">
                            <li @click="selectDxcc(entity)"
                                class="px-3 py-2 cursor-pointer hover:bg-indigo-50"
                                x-text="entity.name"></li>
                        </template>
                    </ul>
                </div>
                <div class="self-end">
                    <button @click="loadAdminLogbook()" class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700">
                        {{ __('app.admin.refresh') }}
                    </button>
                </div>
            </div>
        </div>

        <div class="bg-white border border-gray-200 rounded-lg overflow-hidden">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Call</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Band</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Mode</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Date / Time</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Event</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Operator</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <template x-if="adminLogbook.loading">
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-gray-400">Loading...</td>
                        </tr>
                    </template>
                    <template x-if="!adminLogbook.loading && adminLogbook.data.length === 0">
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-gray-400">No QSOs found.</td>
                        </tr>
                    </template>
                </tbody>
                <template x-for="qso in adminLogbook.data" :key="qso.id">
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
                                <button @click="openQsoSwlModal(qso.id)"
                                        class="text-blue-500 hover:text-blue-700 p-1 rounded hover:bg-blue-50"
                                        title="{{ __('app.swlEntry.addSwl') }}">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M3 18v-6a9 9 0 0 1 18 0v6"/>
                                        <path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3z"/>
                                        <path d="M3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/>
                                    </svg>
                                </button>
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
            </table>
            <div x-show="adminLogbook.last_page > 1" class="px-4 py-3 bg-gray-50 border-t border-gray-100 flex items-center justify-between text-sm text-gray-600">
                <span>{{ __('app.admin.page') }} <span x-text="adminLogbook.current_page"></span> {{ __('app.admin.of') }} <span x-text="adminLogbook.last_page"></span> &mdash; <span x-text="adminLogbook.total"></span> QSOs</span>
                <div class="flex gap-2">
                    <button @click="adminLogbook.page--; loadAdminLogbook()" :disabled="adminLogbook.current_page <= 1"
                            class="px-3 py-1 rounded border border-gray-300 hover:bg-gray-100 disabled:opacity-40 disabled:cursor-not-allowed">&#8592;</button>
                    <button @click="adminLogbook.page++; loadAdminLogbook()" :disabled="adminLogbook.current_page >= adminLogbook.last_page"
                            class="px-3 py-1 rounded border border-gray-300 hover:bg-gray-100 disabled:opacity-40 disabled:cursor-not-allowed">&#8594;</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ── Per-QSO Add SWL Modal (admin logbook) ────────────────────────────────── --}}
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
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-400 font-mono uppercase"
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

    {{-- ── SWL Cabrillo Import tab ─────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'swl'" x-cloak>
        <div class="bg-white border border-gray-200 rounded-lg p-6 mb-6 space-y-5">
            <div>
                <h2 class="text-lg font-semibold text-gray-800 mb-1">{{ __('app.admin.swl.title') }}</h2>
                <p class="text-sm text-gray-500">{{ __('app.admin.swl.desc') }}</p>
            </div>

            <div class="flex flex-wrap gap-4 items-end">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.swl.selectEvent') }}</label>
                    <select x-model="swlImport.eventId"
                            class="border border-gray-300 rounded px-3 py-2 text-sm w-full max-w-xs">
                        <option value="">{{ __('app.admin.swl.allEvents') }}</option>
                        @foreach($events as $event)
                        <option value="{{ $event->id }}">{{ $event->callsign }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.swl.chooseFile') }}</label>
                    <input type="file" accept=".log,.cbr,.txt"
                           @change="swlImport.file = $event.target.files[0]; swlImport.result = null; swlImport.error = ''"
                           class="block text-sm text-gray-700 file:mr-3 file:py-1.5 file:px-3 file:rounded file:border file:border-gray-300 file:bg-gray-50 file:text-sm file:font-medium hover:file:bg-gray-100">
                </div>
                <div>
                    <button @click="uploadSwlCabrillo()"
                            :disabled="!swlImport.file || swlImport.loading"
                            class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed">
                        <span x-show="!swlImport.loading">{{ __('app.admin.swl.upload') }}</span>
                        <span x-show="swlImport.loading" x-cloak>{{ __('app.admin.swl.uploading') }}</span>
                    </button>
                </div>
            </div>

            {{-- Error --}}
            <div x-show="swlImport.error" x-cloak
                 class="bg-red-50 border border-red-200 text-red-700 text-sm rounded px-4 py-3"
                 x-text="swlImport.error"></div>

            {{-- Result --}}
            <div x-show="swlImport.result" x-cloak>
                <h3 class="text-sm font-semibold text-gray-700 mb-3">{{ __('app.admin.swl.resultTitle') }}</h3>
                <dl class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-4">
                    <div class="bg-gray-50 rounded p-3">
                        <dt class="text-xs text-gray-500">{{ __('app.admin.swl.swlCall') }}</dt>
                        <dd class="font-mono font-bold text-gray-900 mt-0.5" x-text="swlImport.result?.swl_call"></dd>
                    </div>
                    <div class="bg-gray-50 rounded p-3">
                        <dt class="text-xs text-gray-500">{{ __('app.admin.swl.totalParsed') }}</dt>
                        <dd class="font-bold text-gray-900 mt-0.5" x-text="swlImport.result?.total"></dd>
                    </div>
                    <div class="bg-green-50 rounded p-3">
                        <dt class="text-xs text-green-700">{{ __('app.admin.swl.matched') }}</dt>
                        <dd class="font-bold text-green-800 mt-0.5" x-text="swlImport.result?.matched"></dd>
                    </div>
                    <div class="bg-yellow-50 rounded p-3">
                        <dt class="text-xs text-yellow-700">{{ __('app.admin.swl.skipped') }}</dt>
                        <dd class="font-bold text-yellow-800 mt-0.5" x-text="swlImport.result?.skipped"></dd>
                    </div>
                    <div class="bg-red-50 rounded p-3">
                        <dt class="text-xs text-red-700">{{ __('app.admin.swl.unmatched') }}</dt>
                        <dd class="font-bold text-red-800 mt-0.5" x-text="swlImport.result?.rejected"></dd>
                    </div>
                </dl>

                <template x-if="swlImport.result?.rejected > 0">
                    <p class="text-sm text-amber-700">
                        {{ __('app.admin.swl.unmatched') }} —
                        <button class="underline font-medium hover:text-amber-900"
                                @click="activeTab = 'rejected-swl'; loadRejectedSwl()">
                            {{ __('app.admin.tabRejectedSwl') }} →
                        </button>
                    </p>
                </template>
            </div>
        </div>
    </div>

    {{-- ── Rejected SWL tab ───────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'rejected-swl'" x-cloak
         x-init="$watch('activeTab', v => { if (v === 'rejected-swl') loadRejectedSwl(); })">
        <div class="bg-white border border-gray-200 rounded-lg p-6 mb-6 space-y-5">
            <div>
                <h2 class="text-lg font-semibold text-gray-800 mb-1">{{ __('app.admin.rejectedSwl.title') }}</h2>
                <p class="text-sm text-gray-500">{{ __('app.admin.rejectedSwl.desc') }}</p>
            </div>

            {{-- Filter bar --}}
            <div class="flex flex-wrap gap-3 items-end">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.rejectedSwl.filterSWLCall') }}</label>
                    <input type="text" x-model="rejectedSwl.filter.swl_call"
                           @input.debounce.400ms="rejectedSwl.page = 1; loadRejectedSwl()"
                           placeholder="DE7WAB…"
                           class="border border-gray-300 rounded px-3 py-2 text-sm w-36 uppercase">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.rejectedSwl.filterReason') }}</label>
                    <select x-model="rejectedSwl.filter.reason"
                            @change="rejectedSwl.page = 1; loadRejectedSwl()"
                            class="border border-gray-300 rounded px-3 py-2 text-sm">
                        <option value="">{{ __('app.admin.rejectedSwl.allReasons') }}</option>
                        <option value="no_match">{{ __('app.admin.rejectedSwl.reasonNoMatch') }}</option>
                        <option value="time_mismatch">{{ __('app.admin.rejectedSwl.reasonTimeMismatch') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.swl.selectEvent') }}</label>
                    <select x-model="rejectedSwl.filter.event_id"
                            @change="rejectedSwl.page = 1; loadRejectedSwl()"
                            class="border border-gray-300 rounded px-3 py-2 text-sm">
                        <option value="">{{ __('app.admin.swl.allEvents') }}</option>
                        @foreach($events as $event)
                        <option value="{{ $event->id }}">{{ $event->callsign }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ml-auto flex gap-2">
                    <button @click="rescanRejectedSwl()"
                            :disabled="rejectedSwl.loading"
                            class="bg-blue-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed">
                        {{ __('app.admin.rejectedSwl.btnRescan') }}
                    </button>
                    <button @click="approveRejectedSwl()"
                            :disabled="!rejectedSwl.selected.length || rejectedSwl.loading"
                            class="bg-green-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed">
                        {{ __('app.admin.rejectedSwl.btnApprove') }}
                    </button>
                    <button @click="dismissRejectedSwl()"
                            :disabled="!rejectedSwl.selected.length || rejectedSwl.loading"
                            class="bg-red-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed">
                        {{ __('app.admin.rejectedSwl.btnDismiss') }}
                    </button>
                </div>
            </div>

            <div class="flex items-center justify-between">
                <p class="text-xs text-gray-400">{{ __('app.admin.rejectedSwl.approveHint') }}</p>
                <p x-show="rejectedSwl.rescanMessage" x-text="rejectedSwl.rescanMessage"
                   class="text-xs text-blue-700 font-medium"></p>
            </div>

            {{-- Loading --}}
            <div x-show="rejectedSwl.loading" x-cloak class="py-8 text-center text-gray-400 text-sm">Loading…</div>

            {{-- Table --}}
            <div x-show="!rejectedSwl.loading" class="overflow-x-auto">
                <table class="min-w-full text-sm divide-y divide-gray-200 border border-gray-200 rounded">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-3 py-2">
                                <input type="checkbox" x-model="rejectedSwl.selectAll"
                                       @change="rejectedSwl.selected = rejectedSwl.selectAll ? rejectedSwl.data.map(e => e.id) : []">
                            </th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-600">{{ __('app.admin.rejectedSwl.colSWLCall') }}</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-600">{{ __('app.admin.rejectedSwl.colHeard') }}</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-600">{{ __('app.admin.rejectedSwl.colBand') }}</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-600">{{ __('app.admin.rejectedSwl.colMode') }}</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-600">{{ __('app.admin.rejectedSwl.colDate') }}</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-600">{{ __('app.admin.rejectedSwl.colEvent') }}</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-600">{{ __('app.admin.rejectedSwl.colReason') }}</th>
                        </tr>
                    </thead>
                    <template x-if="!rejectedSwl.loading && rejectedSwl.data.length === 0">
                        <tbody>
                            <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">{{ __('app.admin.rejectedSwl.empty') }}</td></tr>
                        </tbody>
                    </template>
                    <template x-for="entry in rejectedSwl.data" :key="entry.id">
                        <tbody class="divide-y divide-gray-100">
                            {{-- Main rejected row --}}
                            <tr :class="rejectedSwl.selected.includes(entry.id) ? 'bg-yellow-50' : 'bg-white'">
                                <td class="px-3 py-2 text-center">
                                    <input type="checkbox" :value="entry.id" x-model="rejectedSwl.selected">
                                </td>
                                <td class="px-3 py-2 font-mono font-bold text-gray-900" x-text="entry.swl_call"></td>
                                <td class="px-3 py-2 font-mono text-gray-800" x-text="entry.theircall"></td>
                                <td class="px-3 py-2 text-gray-600" x-text="entry.band ?? '—'"></td>
                                <td class="px-3 py-2 text-gray-600" x-text="entry.mode ?? '—'"></td>
                                <td class="px-3 py-2 text-gray-600 text-xs" x-text="entry.qso_date ? entry.qso_date.substring(0, 16) : '—'"></td>
                                <td class="px-3 py-2 text-gray-600 font-mono text-xs" x-text="entry.event?.callsign ?? '—'"></td>
                                <td class="px-3 py-2">
                                    <span class="inline-block px-2 py-0.5 rounded text-xs font-medium"
                                          :class="entry.reject_reason === 'time_mismatch' ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700'"
                                          x-text="entry.reject_reason === 'time_mismatch' ? '{{ __('app.admin.rejectedSwl.reasonTimeMismatch') }}' : '{{ __('app.admin.rejectedSwl.reasonNoMatch') }}'"></span>
                                </td>
                            </tr>
                            {{-- Near-match sub-row (time_mismatch only) --}}
                            <template x-if="entry.near_match_qso">
                                <tr class="bg-amber-50">
                                    <td colspan="8" class="py-1.5 pr-4 text-xs">
                                        <div class="relative flex items-center" style="padding-left:2.5rem;">
                                            <div class="absolute top-0 bottom-0 w-0.5 bg-amber-300" style="left:1.5rem;bottom:50%"></div>
                                            <div class="absolute h-0.5 bg-amber-300" style="left:1.5rem;top:50%;width:1rem;transform:translateY(-50%)"></div>
                                            <span class="inline-flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                                <span class="bg-amber-100 text-amber-700 font-semibold px-1.5 py-0.5 rounded">{{ __('app.admin.rejectedSwl.nearMatch') }}</span>
                                                <span class="font-mono font-semibold text-amber-800" x-text="entry.near_match_qso.call"></span>
                                                <span class="text-gray-500" x-text="entry.near_match_qso.band + ' ' + entry.near_match_qso.mode"></span>
                                                <span class="text-gray-500 text-xs" x-text="entry.near_match_qso.qso_date ? entry.near_match_qso.qso_date.substring(0,16) : ''"></span>
                                                <span class="text-amber-600 font-medium"
                                                      x-text="'{{ __('app.admin.rejectedSwl.timeDiff') }} ' + entry.near_match_time_diff_seconds + '{{ __('app.admin.rejectedSwl.seconds') }}'"></span>
                                                <template x-if="entry.near_match_qso.event">
                                                    <span class="font-mono text-gray-500" x-text="entry.near_match_qso.event.callsign"></span>
                                                </template>
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                            {{-- Callsign-match sub-rows (logbook hits regardless of time) --}}
                            <template x-if="entry.callsign_matches && entry.callsign_matches.length > 0">
                                <template x-for="(match, matchIdx) in entry.callsign_matches" :key="match.id">
                                    <tr class="bg-blue-50">
                                        <td colspan="8" class="py-1.5 pr-4 text-xs">
                                            <div class="relative flex items-center justify-between" style="padding-left:2.5rem;">
                                                <div class="absolute w-0.5 bg-blue-300"
                                                     :style="matchIdx < entry.callsign_matches.length - 1 ? 'left:1.5rem;top:0;bottom:0' : 'left:1.5rem;top:0;bottom:50%'"></div>
                                                <div class="absolute h-0.5 bg-blue-300" style="left:1.5rem;top:50%;width:1rem;transform:translateY(-50%)"></div>
                                                <span class="inline-flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                                    <span class="bg-blue-100 text-blue-700 font-semibold px-1.5 py-0.5 rounded">{{ __('app.admin.rejectedSwl.callsignMatch') }}</span>
                                                    <span class="font-mono font-semibold text-blue-800" x-text="match.call"></span>
                                                    <span class="text-gray-500" x-text="(match.band ?? '—') + ' ' + (match.mode ?? '—')"></span>
                                                    <span class="text-gray-500" x-text="match.qso_date ? match.qso_date.substring(0,16).replace('T',' ') : '—'"></span>
                                                    <span class="text-blue-600 font-medium" x-text="'Δ ' + match.time_diff_seconds + 's'"></span>
                                                </span>
                                                <button @click="linkRejectedSwl(entry.id, match.id)"
                                                        class="shrink-0 ml-4 px-2 py-0.5 text-xs bg-blue-600 text-white rounded hover:bg-blue-700">
                                                    {{ __('app.admin.rejectedSwl.btnLink') }}
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                            </template>
                        </tbody>
                    </template>
                </table>
            </div>

            {{-- Pagination --}}
            <div x-show="rejectedSwl.last_page > 1" class="px-4 py-3 bg-gray-50 border-t border-gray-100 flex items-center justify-between text-sm text-gray-600">
                <span>{{ __('app.admin.page') }} <span x-text="rejectedSwl.current_page"></span> {{ __('app.admin.of') }} <span x-text="rejectedSwl.last_page"></span> &mdash; <span x-text="rejectedSwl.total"></span></span>
                <div class="flex gap-2">
                    <button @click="rejectedSwl.page--; loadRejectedSwl()" :disabled="rejectedSwl.current_page <= 1"
                            class="px-3 py-1 rounded border border-gray-300 hover:bg-gray-100 disabled:opacity-40 disabled:cursor-not-allowed">&#8592;</button>
                    <button @click="rejectedSwl.page++; loadRejectedSwl()" :disabled="rejectedSwl.current_page >= rejectedSwl.last_page"
                            class="px-3 py-1 rounded border border-gray-300 hover:bg-gray-100 disabled:opacity-40 disabled:cursor-not-allowed">&#8594;</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ── Email Service tab ──────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'config'" x-cloak>
        <div class="bg-white border border-gray-200 rounded-lg p-6 space-y-6">
            <div>
                <h2 class="text-lg font-semibold text-gray-800 mb-1" x-text="t.configTitle"></h2>
                <p class="text-sm text-gray-500" x-text="t.configDesc"></p>
            </div>

            {{-- Driver selection --}}
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1" x-text="t.mailDriver"></label>
                <select x-model="mailForm.mail_driver"
                        class="border border-gray-300 rounded px-3 py-2 text-sm w-full max-w-xs focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <option value="smtp">SMTP</option>
                    <option value="mailgun">Mailgun (API)</option>
                    <option value="postmark">Postmark (API)</option>
                    <option value="resend">Resend (API)</option>
                    <option value="ses">Amazon SES (API)</option>
                    <option value="log" x-text="t.mailDriverLog"></option>
                    <option value="disabled" x-text="t.mailDriverDisabled"></option>
                </select>
            </div>

            {{-- SMTP fields --}}
            <template x-if="mailForm.mail_driver === 'smtp'">
                <div class="space-y-4 pt-2 border-t border-gray-100">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1" x-text="t.smtpHost"></label>
                            <input x-model="mailForm.mail_host" type="text" placeholder="smtp.example.com"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1" x-text="t.smtpPort"></label>
                            <input x-model.number="mailForm.mail_port" type="number" placeholder="587"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1" x-text="t.smtpEncryption"></label>
                            <select x-model="mailForm.mail_encryption"
                                    @change="mailForm.mail_port = {'': 25, 'tls': 587, 'ssl': 465}[$event.target.value] ?? mailForm.mail_port"
                                    class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                                <option value="" x-text="t.encryptionNone"></option>
                                <option value="tls">TLS / STARTTLS</option>
                                <option value="ssl">SSL</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1" x-text="t.smtpUsername"></label>
                            <input x-model="mailForm.mail_username" type="text"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1" x-text="t.smtpPassword"></label>
                            <input x-model="mailForm.mail_password" type="password"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                    </div>
                </div>
            </template>

            {{-- API fields --}}
            <template x-if="['mailgun','postmark','resend','ses'].includes(mailForm.mail_driver)">
                <div class="space-y-4 pt-2 border-t border-gray-100">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1" x-text="t.apiKey"></label>
                            <input x-model="mailForm.mail_api_key" type="password"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div x-show="mailForm.mail_driver === 'mailgun'">
                            <label class="block text-xs font-medium text-gray-700 mb-1" x-text="t.mailgunDomain"></label>
                            <input x-model="mailForm.mail_api_domain" type="text" placeholder="mg.example.com"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                    </div>
                </div>
            </template>

            {{-- From address (always shown except disabled) --}}
            <template x-if="mailForm.mail_driver !== 'disabled'">
                <div class="space-y-4 pt-2 border-t border-gray-100">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1" x-text="t.fromAddress"></label>
                            <input x-model="mailForm.mail_from_address" type="email" placeholder="awards@example.com"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1" x-text="t.fromName"></label>
                            <input x-model="mailForm.mail_from_name" type="text"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                    </div>
                </div>
            </template>

            {{-- Save button --}}
            <div class="flex items-center gap-3">
                <button @click="saveMailConfig()" :disabled="mailSaving"
                        class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700 disabled:opacity-50">
                    <span x-text="mailSaving ? t.saving : t.saveConfig"></span>
                </button>
                <span x-show="mailSaveMsg" x-text="mailSaveMsg" class="text-sm text-green-600"></span>
                <span x-show="mailSaveError" x-text="mailSaveError" class="text-sm text-red-600"></span>
            </div>

            {{-- Test email section --}}
            <div class="pt-4 border-t border-gray-100">
                <p class="text-xs font-medium text-gray-700 mb-2" x-text="t.testEmail"></p>
                <div class="flex gap-2 items-end">
                    <div>
                        <label class="block text-xs text-gray-500 mb-1" x-text="t.testEmailTo"></label>
                        <input x-model="mailTestTo" type="email" placeholder="test@example.com"
                               class="border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    </div>
                    <button @click="sendTestEmail()" :disabled="mailTesting || !mailTestTo"
                            class="bg-green-700 text-white px-4 py-2 rounded text-sm font-medium hover:bg-green-800 disabled:opacity-50">
                        <span x-text="mailTesting ? t.submitting : t.sendTestEmail"></span>
                    </button>
                </div>
                <p x-show="mailTestMsg" x-text="mailTestMsg"
                   :class="mailTestOk ? 'text-green-700' : 'text-red-600'"
                   class="mt-2 text-sm font-medium"></p>
            </div>
        </div>
    </div>

    {{-- ── Tools tab ──────────────────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'tools'" x-cloak>

        {{-- DXCC database update --}}
        <div class="bg-white border border-gray-200 rounded-lg p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-1">{{ __('app.admin.dxccUpdateTitle') }}</h2>
            <p class="text-sm text-gray-500 mb-4">{{ __('app.admin.dxccUpdateDesc') }}</p>
            <div class="flex items-center gap-3">
                <button @click="updateDxcc()" :disabled="dxccUpdate.running"
                        class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700 disabled:opacity-50">
                    <span x-text="dxccUpdate.running ? '{{ __('app.admin.dxccUpdating') }}' : '{{ __('app.admin.dxccUpdateBtn') }}'"></span>
                </button>
            </div>
            <div x-show="dxccUpdate.message" class="mt-4">
                <p :class="dxccUpdate.error ? 'text-red-600' : 'text-green-700'"
                   class="text-sm font-medium" x-text="dxccUpdate.message"></p>
                <p x-show="dxccUpdate.source" class="text-xs text-gray-400 mt-1">
                    {{ __('app.admin.dxccUpdateSource') }}: <span x-text="dxccUpdate.source"></span>
                </p>
            </div>
        </div>

    </div>

    {{-- ── Scheduled Tasks tab ───────────────────────────────────────────────── --}}
    <div x-show="activeTab === 'schedule'" x-cloak>

        <div class="mb-4 flex items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold text-gray-900">{{ __('app.admin.scheduleTitle') }}</h2>
                <p class="text-sm text-gray-500 mt-1">{{ __('app.admin.scheduleDesc') }}</p>
            </div>
            <button @click="scheduleOpenCreate()"
                    x-show="!scheduleCreating"
                    class="inline-flex items-center gap-1.5 bg-indigo-600 text-white px-3 py-2 rounded text-sm font-medium hover:bg-indigo-700 transition shrink-0">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                {{ __('app.admin.scheduleAddTask') }}
            </button>
        </div>

        <div x-show="scheduleLoading" class="text-sm text-gray-400 py-4">Loading…</div>
        <div x-show="scheduleError" x-text="scheduleError" class="text-sm text-red-600 py-4"></div>

        {{-- ── Create new task form ─────────────────────────────────────────── --}}
        <div x-show="scheduleCreating" x-cloak class="bg-white border border-indigo-200 rounded-lg p-5 mb-4">
            <h3 class="font-semibold text-gray-800 mb-4">{{ __('app.admin.scheduleNewTask') }}</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                {{-- Command dropdown --}}
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.scheduleCommand') }}</label>
                    <select x-ref="commandSelect"
                            x-model="scheduleCreateForm.commandName"
                            class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <option value="">{{ __('app.admin.scheduleSelectCommand') }}</option>
                    </select>
                    {{-- description hint for selected command --}}
                    <p x-show="scheduleCreateForm.commandName"
                       class="mt-1 text-xs text-gray-400 font-mono"
                       x-text="scheduleCommandGroups.flatMap(g => g.commands).find(c => c.name === scheduleCreateForm.commandName)?.description ?? ''"></p>
                </div>

                {{-- Arguments --}}
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.scheduleCommandArgs') }}</label>
                    <input type="text" x-model="scheduleCreateForm.commandArgs"
                           placeholder="{{ __('app.admin.scheduleCommandArgsHint') }}"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>

                {{-- Description --}}
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.scheduleDescField') }}</label>
                    <input type="text" x-model="scheduleCreateForm.description"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>

                {{-- Frequency select --}}
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.scheduleFrequency') }}</label>
                    <select x-model="scheduleCreateForm.frequency"
                            class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <option value="everyMinute">{{ __('app.admin.scheduleFreqEveryMin') }}</option>
                        <option value="hourly">{{ __('app.admin.scheduleFreqHourly') }}</option>
                        <option value="daily">{{ __('app.admin.scheduleFreqDaily') }}</option>
                        <option value="weekly">{{ __('app.admin.scheduleFreqWeekly') }}</option>
                        <option value="custom">{{ __('app.admin.scheduleFreqCustom') }}</option>
                    </select>
                </div>

                {{-- Time of day (daily / weekly) --}}
                <div x-show="['daily','weekly'].includes(scheduleCreateForm.frequency)">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.scheduleTimeOfDay') }}</label>
                    <input type="time" x-model="scheduleCreateForm.time_of_day"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>

                {{-- Day of week (weekly only) --}}
                <div x-show="scheduleCreateForm.frequency === 'weekly'">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.scheduleDayOfWeek') }}</label>
                    <select x-model.number="scheduleCreateForm.weekly_day"
                            class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        @foreach(['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $i => $day)
                        <option value="{{ $i }}">{{ $day }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Custom cron expression --}}
                <div x-show="scheduleCreateForm.frequency === 'custom'" class="sm:col-span-2">
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.scheduleCronExpr') }}</label>
                    <input type="text" x-model="scheduleCreateForm.cron_expression"
                           placeholder="* * * * *"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>

                {{-- Enabled toggle --}}
                <div class="flex items-center gap-3 sm:col-span-2">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" x-model="scheduleCreateForm.enabled" class="sr-only peer">
                        <div class="w-9 h-5 bg-gray-200 peer-focus:ring-2 peer-focus:ring-indigo-400 rounded-full peer peer-checked:bg-indigo-600 transition after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-full"></div>
                    </label>
                    <span class="text-sm text-gray-700" x-text="scheduleCreateForm.enabled ? '{{ __('app.admin.scheduleEnabled') }}' : '{{ __('app.admin.scheduleDisabled') }}'"></span>
                </div>

                {{-- Without overlapping toggle --}}
                <div class="flex items-center gap-3">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" x-model="scheduleCreateForm.without_overlapping" class="sr-only peer">
                        <div class="w-9 h-5 bg-gray-200 peer-focus:ring-2 peer-focus:ring-indigo-400 rounded-full peer peer-checked:bg-indigo-600 transition after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-full"></div>
                    </label>
                    <span class="text-sm text-gray-700">{{ __('app.admin.scheduleWithoutOverlapping') }}</span>
                </div>

                {{-- Run in background toggle --}}
                <div class="flex items-center gap-3">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" x-model="scheduleCreateForm.run_in_background" class="sr-only peer">
                        <div class="w-9 h-5 bg-gray-200 peer-focus:ring-2 peer-focus:ring-indigo-400 rounded-full peer peer-checked:bg-indigo-600 transition after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-full"></div>
                    </label>
                    <span class="text-sm text-gray-700">{{ __('app.admin.scheduleRunInBackground') }}</span>
                </div>
            </div>

            <div class="flex items-center gap-3 mt-4">
                <button @click="scheduleSubmitCreate()" :disabled="scheduleCreateSaving"
                        class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700 disabled:opacity-50 transition">
                    <span x-text="scheduleCreateSaving ? '{{ __('app.admin.scheduleCreating') }}' : '{{ __('app.admin.scheduleCreate') }}'"></span>
                </button>
                <button @click="scheduleCancelCreate()"
                        class="text-sm text-gray-500 hover:text-gray-700 px-3 py-2 rounded hover:bg-gray-100 transition">
                    {{ __('app.admin.scheduleCancel') }}
                </button>
                <span x-show="scheduleCreateError" x-text="scheduleCreateError" class="text-sm text-red-600 ml-2"></span>
            </div>
        </div>

        <template x-for="task in scheduleTasks" :key="task.id">
            <div class="bg-white border border-gray-200 rounded-lg p-5 mb-4">

                {{-- Header row --}}
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="font-semibold text-gray-800 font-mono text-sm" x-text="task.command"></h3>
                            {{-- enabled badge --}}
                            <template x-if="!task.enabled">
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-gray-100 text-gray-500 uppercase">{{ __('app.admin.scheduleDisabled') }}</span>
                            </template>
                        </div>
                        <p class="text-xs text-gray-500 mt-0.5" x-text="task.description"></p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        {{-- last-run status badge --}}
                        <template x-if="task.last_status === 'success'">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">
                                <span class="w-1.5 h-1.5 rounded-full bg-green-500 inline-block"></span>
                                {{ __('app.admin.scheduleStatusSuccess') }}
                            </span>
                        </template>
                        <template x-if="task.last_status === 'failure'">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                                <span class="w-1.5 h-1.5 rounded-full bg-red-500 inline-block"></span>
                                {{ __('app.admin.scheduleStatusFailure') }}
                            </span>
                        </template>
                        <template x-if="task.last_status === 'running'">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-700">
                                <span class="w-1.5 h-1.5 rounded-full bg-yellow-500 inline-block animate-pulse"></span>
                                {{ __('app.admin.scheduleStatusRunning') }}
                            </span>
                        </template>
                        <template x-if="!task.last_status">
                            <span class="text-xs text-gray-400">{{ __('app.admin.scheduleNeverRun') }}</span>
                        </template>
                        {{-- Run now button --}}
                        <button @click="scheduleRunNow(task)"
                                x-show="scheduleEditing !== task.id"
                                :disabled="scheduleRunningId === task.id"
                                :title="scheduleRunningId === task.id ? 'Running…' : 'Run now'"
                                class="p-1.5 rounded text-green-600 hover:text-green-800 hover:bg-green-50 disabled:opacity-40 transition">
                            <template x-if="scheduleRunningId !== task.id">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M8 5v14l11-7z"/>
                                </svg>
                            </template>
                            <template x-if="scheduleRunningId === task.id">
                                <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83" stroke-linecap="round"/>
                                </svg>
                            </template>
                        </button>
                        {{-- Edit button --}}
                        <button @click="scheduleStartEdit(task)"
                                x-show="scheduleEditing !== task.id"
                                class="text-xs text-indigo-600 hover:text-indigo-800 font-medium px-2 py-1 rounded hover:bg-indigo-50 transition">
                            {{ __('app.admin.scheduleEdit') }}
                        </button>
                        {{-- Delete button --}}
                        <button @click="scheduleDeleteTask(task)"
                                x-show="scheduleEditing !== task.id"
                                class="text-xs text-red-500 hover:text-red-700 font-medium px-2 py-1 rounded hover:bg-red-50 transition">
                            {{ __('app.admin.scheduleDelete') }}
                        </button>
                    </div>
                </div>

                {{-- Info row (read mode) --}}
                <div x-show="scheduleEditing !== task.id" class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                    <div>
                        <span class="text-gray-400 uppercase tracking-wide font-semibold">{{ __('app.admin.scheduleFrequency') }}</span>
                        <p class="text-gray-700 mt-0.5" x-text="task.human_frequency"></p>
                    </div>
                    <div>
                        <span class="text-gray-400 uppercase tracking-wide font-semibold">{{ __('app.admin.scheduleNextRun') }}</span>
                        <p class="text-gray-700 mt-0.5" x-text="task.next_run"></p>
                    </div>
                    <div>
                        <span class="text-gray-400 uppercase tracking-wide font-semibold">{{ __('app.admin.scheduleLastRun') }}</span>
                        <p class="text-gray-700 mt-0.5" x-text="task.last_run ?? '—'"></p>
                    </div>
                    <div>
                        <span class="text-gray-400 uppercase tracking-wide font-semibold">{{ __('app.admin.scheduleDuration') }}</span>
                        <p class="text-gray-700 mt-0.5" x-text="task.last_duration !== null ? task.last_duration + 's' : '—'"></p>
                    </div>
                </div>

                {{-- Edit form --}}
                <div x-show="scheduleEditing === task.id" class="mt-4 border-t border-gray-100 pt-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                        {{-- Frequency select --}}
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.scheduleFrequency') }}</label>
                            <select x-model="scheduleEditForm.frequency"
                                    class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                                <option value="everyMinute">{{ __('app.admin.scheduleFreqEveryMin') }}</option>
                                <option value="hourly">{{ __('app.admin.scheduleFreqHourly') }}</option>
                                <option value="daily">{{ __('app.admin.scheduleFreqDaily') }}</option>
                                <option value="weekly">{{ __('app.admin.scheduleFreqWeekly') }}</option>
                                <option value="custom">{{ __('app.admin.scheduleFreqCustom') }}</option>
                            </select>
                        </div>

                        {{-- Time of day (daily / weekly) --}}
                        <div x-show="['daily','weekly'].includes(scheduleEditForm.frequency)">
                            <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.scheduleTimeOfDay') }}</label>
                            <input type="time" x-model="scheduleEditForm.time_of_day"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>

                        {{-- Day of week (weekly only) --}}
                        <div x-show="scheduleEditForm.frequency === 'weekly'">
                            <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.scheduleDayOfWeek') }}</label>
                            <select x-model.number="scheduleEditForm.weekly_day"
                                    class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                                @foreach(['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $i => $day)
                                <option value="{{ $i }}">{{ $day }}</option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Custom cron expression --}}
                        <div x-show="scheduleEditForm.frequency === 'custom'" class="sm:col-span-2">
                            <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('app.admin.scheduleCronExpr') }}</label>
                            <input type="text" x-model="scheduleEditForm.cron_expression"
                                   placeholder="* * * * *"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>

                        {{-- Enabled toggle --}}
                        <div class="flex items-center gap-3 sm:col-span-2">
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" x-model="scheduleEditForm.enabled" class="sr-only peer">
                                <div class="w-9 h-5 bg-gray-200 peer-focus:ring-2 peer-focus:ring-indigo-400 rounded-full peer peer-checked:bg-indigo-600 transition after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-full"></div>
                            </label>
                            <span class="text-sm text-gray-700" x-text="scheduleEditForm.enabled ? '{{ __('app.admin.scheduleEnabled') }}' : '{{ __('app.admin.scheduleDisabled') }}'"></span>
                        </div>

                        {{-- Without overlapping toggle --}}
                        <div class="flex items-center gap-3">
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" x-model="scheduleEditForm.without_overlapping" class="sr-only peer">
                                <div class="w-9 h-5 bg-gray-200 peer-focus:ring-2 peer-focus:ring-indigo-400 rounded-full peer peer-checked:bg-indigo-600 transition after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-full"></div>
                            </label>
                            <span class="text-sm text-gray-700">{{ __('app.admin.scheduleWithoutOverlapping') }}</span>
                        </div>

                        {{-- Run in background toggle --}}
                        <div class="flex items-center gap-3">
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" x-model="scheduleEditForm.run_in_background" class="sr-only peer">
                                <div class="w-9 h-5 bg-gray-200 peer-focus:ring-2 peer-focus:ring-indigo-400 rounded-full peer peer-checked:bg-indigo-600 transition after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-full"></div>
                            </label>
                            <span class="text-sm text-gray-700">{{ __('app.admin.scheduleRunInBackground') }}</span>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 mt-4">
                        <button @click="scheduleSaveEdit(task)" :disabled="scheduleSaving"
                                class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700 disabled:opacity-50 transition">
                            <span x-text="scheduleSaving ? '{{ __('app.admin.scheduleSaving') }}' : '{{ __('app.admin.scheduleSave') }}'"></span>
                        </button>
                        <button @click="scheduleCancelEdit()"
                                class="text-sm text-gray-500 hover:text-gray-700 px-3 py-2 rounded hover:bg-gray-100 transition">
                            {{ __('app.admin.scheduleCancel') }}
                        </button>
                        <span x-show="scheduleEditError" x-text="scheduleEditError" class="text-sm text-red-600 ml-2"></span>
                    </div>
                </div>

                {{-- Last output --}}
                <template x-if="task.last_output && scheduleEditing !== task.id">
                    <div class="mt-3 bg-gray-50 rounded p-3 text-xs font-mono text-gray-700 whitespace-pre-wrap break-words" x-text="task.last_output"></div>
                </template>

                {{-- Recent history --}}
                <template x-if="task.recent_logs && task.recent_logs.length > 1 && scheduleEditing !== task.id">
                    <div class="mt-4">
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">{{ __('app.admin.scheduleHistory') }}</p>
                        <div class="divide-y divide-gray-100">
                            <template x-for="log in task.recent_logs.slice(1)" :key="log.id">
                                <div class="flex items-center justify-between py-1.5 text-xs">
                                    <span x-text="log.started_at ?? '—'" class="text-gray-500 font-mono"></span>
                                    <span :class="{
                                        'text-green-600': log.status === 'success',
                                        'text-red-600':   log.status === 'failure',
                                        'text-yellow-600':log.status === 'running'
                                    }" x-text="log.status" class="font-semibold capitalize"></span>
                                    <span class="text-gray-400" x-text="log.duration !== null ? log.duration + 's' : '—'"></span>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

            </div>
        </template>
    </div>

</div>
@endsection

@push('scripts')
<script>
function adminPanel() {
    const t = @js(__('app.admin'));
    return {
        t,
        activeTab: 'events',
        tabs: [
             { id: 'events',      label: t.tabEvents },
             { id: 'awards',      label: t.tabAwards },
             { id: 'logs',        label: t.tabLogs },
             { id: 'lotw',        label: t.tabLotw },
             { id: 'qrz',         label: t.tabQrz },
             { id: 'qrz-status',  label: t.tabQrzStatus ?? 'QRZ Status' },
             { id: 'rejected',     label: t.tabRejected },
             { id: 'swl',          label: t.tabSwl ?? 'SWL Import' },
             { id: 'rejected-swl', label: t.tabRejectedSwl ?? 'Rejected SWL' },
          ],
        // ── New event form
        newEvent: { slug: '', callsign: '', name: '', start_date: '', end_date: '' },
        newEventSlugTouched: false,
        eventSaving: false,
        eventError: '',

        // ── New user form
        newUser: { callsign: '', password: '', role: 'operator', email: '' },
        newUserSaving: false,
        newUserError: '',

        // ── Event test runner
        eventTest: {
            running: false,
            eventId: null,
            callsign: '',
            error: '',
            report: null,
        },

        // ── Awards
        awardsEventId: '',
        awards: [],

        // ── Logs
        logsEventId: '',
        logsPage: 1,
        logs: {},

        // ── LoTW
        lotwEventId: '',
        lotwEvCache: null,
        lotwForm: {},
        lotwSaving: false,
        lotwSaveMsg: '',
        lotwCertUploading: false,
        lotwCertError: '',
        lotwSubmitting: false,
        lotwResult: '',
        lotwResultOk: false,
        lotwResultNeutral: false,

        // ── QRZ
        qrzEventId: '',
        qrzForm: {},
        qrzSaving: false,
        qrzSaveMsg: '',
        qrzSubmitting: false,
        qrzResult: '',
        qrzResultOk: false,

        // ── Sessions / Stats / Logbook (tabs moved to /dashboard/activity;
        //    state kept here to avoid Alpine.js binding errors in hidden sections)
        _sessionsEventOptions: [],
        sessionsEventIds: [],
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
        statsEventId: '',
        statsLoading: false,
        statsError: '',
        stats: { bands: [], modes: [], totalQsos: 0 },
        statsOperators: [],
        statsActivity: [],
        adminLogbook: {
            eventId: '', userId: '', call: '', dateFrom: '', dateTo: '', band: '', mode: '',
            dxccQuery: '', dxccNumber: null, dxccCountriesList: [], dxccSuggestions: [], dxccOpen: false,
            data: [], loading: false, page: 1, current_page: 1, last_page: 1, total: 0,
        },

        // ── Per-QSO SWL modal
        qsoSwlModal: {
            open: false, qsoId: null,
            swl_call: '', rst_rcvd: '', swl_name: '', swl_qth: '',
            saving: false, error: '',
        },

        // ── SWL Cabrillo import
        swlImport: {
            eventId: '',
            file: null,
            loading: false,
            error: '',
            result: null,
        },

        // ── Rejected SWL entries
        rejectedSwl: {
            filter: { event_id: '', swl_call: '', reason: '' },
            data: [], total: 0, current_page: 1, last_page: 1,
            page: 1,
            loading: false,
            selected: [],
            selectAll: false,
            rescanMessage: '',
        },

        // ── Rejected QSOs
        rejectedFilter: { event_id: '', user_id: '', date_from: '', date_to: '', status: '', reason: '' },
        rejectedData: { data: [], total: 0, current_page: 1, last_page: 1 },
        rejectedPage: 1,
        rejectedSelected: [],
        rejectedLoading: false,

        // ── Tools
        dxccUpdate: {
            running: false,
            message: '',
            source: '',
            error: false,
        },

        // ── Scheduled Tasks
        scheduleTasks: [],
        scheduleLoading: false,
        scheduleLoaded: false,
        scheduleError: '',
        scheduleEditing: null,
        scheduleEditForm: { frequency: 'daily', time_of_day: '00:00', weekly_day: 1, cron_expression: '', enabled: true, without_overlapping: true, run_in_background: false },
        scheduleSaving: false,
        scheduleEditError: '',
        scheduleRunningId: null,
        scheduleCreating: false,
        scheduleCreateForm: { commandName: '', commandArgs: '', description: '', frequency: 'daily', time_of_day: '00:00', weekly_day: 1, cron_expression: '', enabled: true, without_overlapping: true, run_in_background: false },
        scheduleCreateSaving: false,
        scheduleCreateError: '',
        scheduleCommandGroups: [],
        scheduleCommandsLoaded: false,

        // ── Backup
        _backupInitLoaded: false,
        backupCreating: false,
        backupUploading: false,
        backupLast: null,
        backups: [],
        usersBackupCreating: false,
        usersBackupLast: null,
        eventBackupCreating: false,
        eventBackupLast: null,
        eventBackupId: '',
        eventsForBackup: [],

        // ── Email Service
        mailForm: {
            mail_driver: 'log',
            mail_host: '', mail_port: 587, mail_encryption: 'tls',
            mail_username: '', mail_password: '',
            mail_api_service: '', mail_api_key: '', mail_api_domain: '',
            mail_from_address: '', mail_from_name: '',
        },
        mailSaving: false,
        mailSaveMsg: '',
        mailSaveError: '',
        mailTestTo: '',
        mailTesting: false,
        mailTestMsg: '',
        mailTestOk: false,
        mailLoaded: false,

        // ── Admin upload modal
        uploadModal: {
            open: false,
            eventId: '',
            userId: '',
            forceOperator: false,
            saving: false,
            error: '',
            result: null,
        },

        // ── Uploaders modal
        uploadersModal: {
            open: false, eventId: null, callsign: '', list: [],
            newCallsign: '', saving: false, error: '', suggestions: [],
        },

        // ── Diploma template modal
        diplomaModal: {
            open: false, eventId: null, callsign: '', hasTemplate: false,
            saving: false, simulating: false, error: '',
            fields: [],        // PDF AcroForm field names
            mapping: [],       // [{pdf_field, system_value, format?, content?}]
            fieldsLoading: false, fieldsError: '',
            mappingSaving: false,
            fonts: [],         // custom uploaded fonts [{slug, label}]
            fontUploading: false, fontError: '',
        },

        // ── Diploma criteria modal
        conditionsModal: {
            open: false, eventId: null, callsign: '',
            saving: false, error: '',
            activeTab: 'general',
            general: { minQsos: 1, modes: [], bands: [], maxPerBandMode: 0 },
            sameDxccSameContinent: { enabled: false, minQsos: 0, modes: [], bands: [], maxPerBandMode: 0 },
            sameContinentDifferentDxcc: { enabled: false, minQsos: 0, modes: [], bands: [], maxPerBandMode: 0 },
            differentContinent: { enabled: false, minQsos: 0, modes: [], bands: [], maxPerBandMode: 0 },
        },

        // ── Band/Mode restriction modal
        bandModeModal: {
            open: false, eventId: null, callsign: '',
            bands: ['160m','80m','60m','40m','30m','20m','17m','15m','12m','10m','6m','2m','70cm','13cm'],
            modes: ['CW','SSB','FT8','FT4','RTTY','PSK31','AM','FM'],
            matrix: {},
            saving: false, error: '',
        },

        init() {
            const allTabs = ['events','awards','logs','lotw','qrz','qrz-status','rejected','users','backup','config','tools','schedule'];

            const applyHash = () => {
                const hash = window.location.hash.slice(1);
                if (hash && allTabs.includes(hash)) this.activeTab = hash;
            };

            applyHash();
            window.addEventListener('hashchange', applyHash);

            // $watch only fires on changes, not the initial value set by applyHash()
            if (this.activeTab === 'schedule') this.loadSchedule();
            if (this.activeTab === 'config')   this.loadMailConfig();
            if (this.activeTab === 'backup') {
                this._backupInitLoaded = true;
                this.loadBackups();
                this.apiFetch('{{ route('admin.backup.events.list') }}')
                    .then(d => { this.eventsForBackup = d.events ?? []; })
                    .catch(() => {});
            }

            this.loadLogs();
            this.$watch('newEvent.callsign', value => {
                if (this.newEventSlugTouched) return;
                this.newEvent.slug = value.toLowerCase()
                    .replace(/[^a-z0-9]+/g, '-')
                    .replace(/^-+|-+$/g, '');
            });
            this.$watch('activeTab', (tab) => {
                if (tab === 'schedule' && !this.scheduleLoaded) {
                    this.loadSchedule();
                }
                if (tab === 'config' && !this.mailLoaded) {
                    this.loadMailConfig();
                }
                if (tab === 'backup' && !this._backupInitLoaded) {
                    this._backupInitLoaded = true;
                    this.loadBackups();
                    this.apiFetch('{{ route('admin.backup.events.list') }}')
                        .then(d => { this.eventsForBackup = d.events ?? []; })
                        .catch(() => {});
                }
            });

        },

        async apiFetch(url, options = {}) {
            const headers = options.headers || {};
            if (options.body && !(options.body instanceof FormData)) {
                headers['Content-Type'] = 'application/json';
            }
            headers['Accept']       = 'application/json';
            headers['X-CSRF-TOKEN'] = document.querySelector('meta[name=csrf-token]')?.content ?? '';

            const res = await fetch(url, { ...options, headers });
            if (!res.ok) {
                const data = await res.json().catch(() => ({}));
                throw new Error(data.message || `HTTP ${res.status}`);
            }
            return res.json();
        },

        async createEvent() {
            if (this.eventSaving) return;
            this.eventSaving = true;
            this.eventError  = '';
            try {
                await this.apiFetch('{{ route('admin.events.store') }}', {
                    method: 'POST',
                    body: JSON.stringify(this.newEvent),
                });
                window.location.reload();
            } catch (e) {
                this.eventError = e.message;
            } finally {
                this.eventSaving = false;
            }
        },

        async runEventTest(eventId, callsign) {
            this.eventTest.running = true;
            this.eventTest.eventId = eventId;
            this.eventTest.callsign = callsign;
            this.eventTest.error = '';
            this.eventTest.report = null;
            try {
                const data = await this.apiFetch(`/admin/events/${eventId}/test-run`, {
                    method: 'POST',
                    body: JSON.stringify({}),
                });
                this.eventTest.report = data;
            } catch (e) {
                this.eventTest.error = e.message;
            } finally {
                this.eventTest.running = false;
            }
        },

        async createUser() {
            if (this.newUserSaving) return;
            this.newUserSaving = true;
            this.newUserError  = '';
            try {
                await this.apiFetch('{{ route('admin.users.store') }}', {
                    method: 'POST',
                    body: JSON.stringify(this.newUser),
                });
                window.location.reload();
            } catch (e) {
                this.newUserError = e.message;
            } finally {
                this.newUserSaving = false;
            }
        },

        async updateUserRole(id, role) {
            try {
                await this.apiFetch(`/admin/users/${id}`, { method: 'PATCH', body: JSON.stringify({ role }) });
            } catch (e) {
                alert(e.message);
                window.location.reload();
            }
        },

        async sendPasswordReset(id) {
            if (!confirm('{{ __('app.admin.confirmSendReset') }}')) return;
            try {
                const data = await this.apiFetch(`/admin/users/${id}/send-reset`, { method: 'POST' });
                alert(data.message);
            } catch (e) {
                alert(e.message);
            }
        },

        async deactivateUser(id, callsign) {
            if (!confirm(t.confirmDeactivateUser.replace(':callsign', callsign))) return;
            try {
                await this.apiFetch(`/admin/users/${id}`, {
                    method: 'PATCH',
                    body: JSON.stringify({ is_active: false }),
                });
                window.location.reload();
            } catch (e) {
                alert(e.message);
            }
        },

        async deleteUser(id, callsign) {
            if (!confirm(t.confirmDeleteUser.replace(':callsign', callsign))) return;
            try {
                await this.apiFetch(`/admin/users/${id}`, { method: 'DELETE' });
                window.location.reload();
            } catch (e) {
                alert(e.message);
            }
        },

        async reactivateUser(id, callsign) {
            if (!confirm(t.confirmReactivateUser.replace(':callsign', callsign))) return;
            try {
                await this.apiFetch(`/admin/users/${id}`, {
                    method: 'PATCH',
                    body: JSON.stringify({ is_active: true }),
                });
                window.location.reload();
            } catch (e) {
                alert(e.message);
            }
        },

        async loadAwards() {
            if (!this.awardsEventId) { this.awards = []; return; }
            try {
                this.awards = await this.apiFetch(`/admin/events/${this.awardsEventId}/awards`);
            } catch (e) {
                alert(e.message);
            }
        },

        async deleteAward(award) {
            if (!confirm(t.confirmDeleteAward.replace(':callsign', award.callsign))) return;
            try {
                await this.apiFetch(`/admin/awards/${award.id}`, { method: 'DELETE' });
                this.awards = this.awards.filter(a => a.id !== award.id);
            } catch (e) {
                alert(e.message);
            }
        },

        async deleteAwardPdf(award) {
            if (!confirm(t.confirmDeleteAwardPdf.replace(':callsign', award.callsign))) return;
            try {
                await this.apiFetch(`/admin/awards/${award.id}/pdf`, { method: 'DELETE' });
                award.pdf_path = null;
            } catch (e) {
                alert(e.message);
            }
        },

        async loadLogs() {
            const params = new URLSearchParams({ page: this.logsPage });
            if (this.logsEventId) params.append('event_id', this.logsEventId);
            try {
                this.logs = await this.apiFetch(`/admin/logs?${params.toString()}`);
            } catch (e) {
                console.error(e);
            }
        },

        async deleteLog(log) {
            if (!confirm(t.confirmDeleteLog.replace(':filename', log.filename))) return;
            try {
                await this.apiFetch(`/admin/logs/${log.id}`, { method: 'DELETE' });
                this.loadLogs();
            } catch (e) {
                alert(e.message);
            }
        },

        // ─── Diploma template modal ─────────────────────────────────────────────

        async openDiploma(eventId, callsign) {
            this.diplomaModal = {
                open: true, eventId, callsign, hasTemplate: false,
                saving: false, simulating: false, error: '',
                fields: [], mapping: [],
                fieldsLoading: true, fieldsError: '', mappingSaving: false,
                fonts: [], fontUploading: false, fontError: '',
                // Event-level typography
                font: '', spacing: '', color: '', offsetX: 0, offsetY: 0,
            };

            this.loadFonts();

            try {
                const event = await this.apiFetch(`/admin/events/${eventId}`);
                const hasTemplate = !!event.diploma_pdf_path;
                
                this.diplomaModal.hasTemplate = hasTemplate;
                this.diplomaModal.font         = event.diploma_font    ?? '';
                this.diplomaModal.spacing      = event.diploma_font_spacing ?? '';
                this.diplomaModal.color        = event.diploma_font_color   ?? '';
                this.diplomaModal.offsetX      = event.diploma_offset_x ?? 0;
                this.diplomaModal.offsetY      = event.diploma_offset_y ?? 0;

                if (hasTemplate) {
                    await this.loadDiplomaFields();
                }
            } catch (e) {
                this.diplomaModal.error = 'Failed to load event data: ' + e.message;
            } finally {
                this.diplomaModal.fieldsLoading = false;
            }
        },

        async loadFonts() {
            try {
                const data = await this.apiFetch('/admin/fonts');
                const saved = this.diplomaModal.font;
                this.diplomaModal.fonts = data.fonts ?? [];
                // Re-apply the saved font after options are added to the DOM
                // so the browser's select element picks up the correct option.
                if (saved) {
                    this.diplomaModal.font = '';
                    this.$nextTick(() => { this.diplomaModal.font = saved; });
                }
            } catch (_) {}
        },

        async uploadFont() {
            const file = this.$refs.fontFile?.files?.[0];
            if (!file) return;
            this.diplomaModal.fontUploading = true;
            this.diplomaModal.fontError = '';
            const fd = new FormData();
            fd.append('font', file);
            fd.append('_token', document.querySelector('meta[name="csrf-token"]').content);
            try {
                const res = await fetch('/admin/fonts', { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error ?? 'Upload failed');
                this.diplomaModal.fonts.push(data);
                this.$refs.fontFile.value = '';
            } catch (e) {
                this.diplomaModal.fontError = e.message;
            } finally {
                this.diplomaModal.fontUploading = false;
            }
        },

        async deleteFont(slug) {
            if (!confirm('{{ __('app.admin.removeFont') }}?')) return;
            try {
                await this.apiFetch(`/admin/fonts/${slug}`, { method: 'DELETE' });
                this.diplomaModal.fonts = this.diplomaModal.fonts.filter(f => f.slug !== slug);
            } catch (e) {
                this.diplomaModal.fontError = e.message;
            }
        },

        async loadDiplomaFields() {
            this.diplomaModal.fieldsLoading = true;
            this.diplomaModal.fieldsError   = '';
            try {
                const data = await this.apiFetch(`/admin/events/${this.diplomaModal.eventId}/diploma-fields`);
                this.diplomaModal.fields = (data.fields ?? []).map(
                    f => typeof f === 'string' ? {name: f, x: 0, y: 0, w: 0, h: 0} : f
                );
                const existing = Array.isArray(data.mapping) && data.mapping.length && data.mapping[0]?.pdf_field
                    ? data.mapping : [];
                if (this.diplomaModal.fields.length > 0) {
                    this.diplomaModal.mapping = this.diplomaModal.fields.map(fieldInfo => {
                        const found = existing.find(m => m.pdf_field === fieldInfo.name);
                        const base  = { pdf_field: fieldInfo.name, system_value: '', format: 'd.m.Y', content: '',
                                        align: 'L', size: '', x: fieldInfo.x, y: fieldInfo.y, w: fieldInfo.w, h: fieldInfo.h };
                        if (found) return { ...base, ...found, x: fieldInfo.x, y: fieldInfo.y, w: fieldInfo.w, h: fieldInfo.h };
                        return base;
                    });
                } else {
                    this.diplomaModal.mapping = existing;
                }
            } catch (e) {
                this.diplomaModal.fieldsError = e.message;
            } finally {
                this.diplomaModal.fieldsLoading = false;
            }
        },

        async uploadTemplate() {
            const file = this.$refs.templateFile?.files?.[0];
            if (!file) { this.diplomaModal.error = 'Select a file'; return; }
            this.diplomaModal.saving = true;
            this.diplomaModal.error  = '';
            try {
                const fd = new FormData();
                fd.append('template', file);
                fd.append('_token', document.querySelector('meta[name="csrf-token"]').content);
                const res = await fetch(`/admin/events/${this.diplomaModal.eventId}/diploma-template`, { method: 'POST', body: fd });
                if (!res.ok) throw new Error((await res.json()).message ?? 'Upload failed');
                this.diplomaModal.hasTemplate = true;
                await this.loadDiplomaFields();
            } catch (e) {
                this.diplomaModal.error = e.message;
            } finally {
                this.diplomaModal.saving = false;
            }
        },

        async deleteTemplate() {
            if (!confirm('{{ __('app.admin.removeTemplate') }}?')) return;
            try {
                await this.apiFetch(`/admin/events/${this.diplomaModal.eventId}/diploma-template`, { method: 'DELETE' });
                this.diplomaModal.hasTemplate = false;
                this.diplomaModal.fields      = [];
                this.diplomaModal.mapping     = [];
            } catch (e) {
                this.diplomaModal.error = e.message;
            }
        },

        async simulateDiploma() {
            // First save current mapping so the simulation reflects latest changes
            await this.saveDiplomaMapping();

            this.diplomaModal.simulating = true;
            this.diplomaModal.error = '';
            try {
                const res = await fetch(`/admin/events/${this.diplomaModal.eventId}/diploma-simulate`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
                    },
                });

                if (!res.ok) throw new Error((await res.json()).message ?? 'Simulation failed');

                const blob = await res.blob();
                const url = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = `simulation_${this.diplomaModal.callsign}.pdf`;
                document.body.appendChild(a);
                a.click();
                a.remove();
                window.URL.revokeObjectURL(url);
            } catch (e) {
                this.diplomaModal.error = e.message;
            } finally {
                this.diplomaModal.simulating = false;
            }
        },

        async saveDiplomaMapping() {
            this.diplomaModal.mappingSaving = true;
            this.diplomaModal.fieldsError   = '';
            try {
                await this.apiFetch(`/admin/events/${this.diplomaModal.eventId}`, {
                    method: 'PATCH',
                    body: JSON.stringify({
                        diploma_pdf_mapping: this.diplomaModal.mapping,
                        diploma_font:        this.diplomaModal.font,
                        diploma_font_spacing:this.diplomaModal.spacing,
                        diploma_font_color:  this.diplomaModal.color,
                        diploma_offset_x:    this.diplomaModal.offsetX,
                        diploma_offset_y:    this.diplomaModal.offsetY,
                    }),
                });
            } catch (e) {
                this.diplomaModal.fieldsError = e.message;
            } finally {
                this.diplomaModal.mappingSaving = false;
            }
        },

        // ─── Diploma criteria modal ─────────────────────────────────────────────

        async openConditions(eventId, callsign) {
            this.conditionsModal.open = true;
            this.conditionsModal.callsign = callsign;
            this.conditionsModal.eventId = eventId;
            this.conditionsModal.error = null;
            this.conditionsModal.activeTab = 'general';
            this.conditionsModal.saving = true;

            try {
                const event = await this.apiFetch(`/admin/events/${eventId}`);
                const conditions = event.diploma_conditions || {};

                this.conditionsModal.general = this.criteriaSetToModal(conditions);
                this.conditionsModal.sameDxccSameContinent = this.criteriaSetToModal(conditions.criteria?.sameDxccSameContinent, !!conditions.criteria?.sameDxccSameContinent);
                this.conditionsModal.sameContinentDifferentDxcc = this.criteriaSetToModal(conditions.criteria?.sameContinentDifferentDxcc, !!conditions.criteria?.sameContinentDifferentDxcc);
                this.conditionsModal.differentContinent = this.criteriaSetToModal(conditions.criteria?.differentContinent, !!conditions.criteria?.differentContinent);
            } catch (e) {
                this.conditionsModal.error = 'Failed to load conditions: ' + e.message;
            } finally {
                this.conditionsModal.saving = false;
            }
        },

        criteriaSetToModal(set, enabled = true) {
            return {
                enabled,
                minQsos: set?.min_qsos ?? (enabled ? 1 : 0),
                modes:   set?.modes    ?? [],
                bands:   set?.bands    ?? [],
                maxPerBandMode: set?.max_per_band_mode ?? 0,
            };
        },

        async saveConditions() {
            this.conditionsModal.saving = true;
            this.conditionsModal.error = null;
            try {
                const c = this.conditionsModal;
                const body = {
                    min_qsos: c.general.minQsos,
                    modes:    c.general.modes,
                    bands:    c.general.bands,
                    max_per_band_mode: c.general.maxPerBandMode,
                    criteria: {
                        sameDxccSameContinent:      c.sameDxccSameContinent.enabled      ? { min_qsos: c.sameDxccSameContinent.minQsos, modes: c.sameDxccSameContinent.modes, bands: c.sameDxccSameContinent.bands, max_per_band_mode: c.sameDxccSameContinent.maxPerBandMode } : null,
                        sameContinentDifferentDxcc: c.sameContinentDifferentDxcc.enabled ? { min_qsos: c.sameContinentDifferentDxcc.minQsos, modes: c.sameContinentDifferentDxcc.modes, bands: c.sameContinentDifferentDxcc.bands, max_per_band_mode: c.sameContinentDifferentDxcc.maxPerBandMode } : null,
                        differentContinent:         c.differentContinent.enabled         ? { min_qsos: c.differentContinent.minQsos, modes: c.differentContinent.modes, bands: c.differentContinent.bands, max_per_band_mode: c.differentContinent.maxPerBandMode } : null,
                    }
                };
                await this.apiFetch(`/admin/events/${c.eventId}`, {
                    method: 'PATCH',
                    body: JSON.stringify({ diploma_conditions: body }),
                });
                this.conditionsModal.open = false;
                window.location.reload();
            } catch (e) {
                this.conditionsModal.error = e.message;
            } finally {
                this.conditionsModal.saving = false;
            }
        },

        // ─── Band/Mode restriction modal ────────────────────────────────────────

        async openBandMode(eventId, callsign) {
            this.bandModeModal.open = true;
            this.bandModeModal.eventId = eventId;
            this.bandModeModal.callsign = callsign;
            this.bandModeModal.error = null;
            this.bandModeModal.saving = true;
            try {
                const event = await this.apiFetch(`/admin/events/${eventId}`);
                this.bandModeModal.matrix = event.allowed_band_modes || {};
            } catch (e) {
                this.bandModeModal.error = e.message;
            } finally {
                this.bandModeModal.saving = false;
            }
        },

        isBandModeAllowed(band, mode) {
            return !!(this.bandModeModal.matrix[band] && this.bandModeModal.matrix[band].includes(mode));
        },

        toggleBandMode(band, mode) {
            if (!this.bandModeModal.matrix[band]) this.bandModeModal.matrix[band] = [];
            const idx = this.bandModeModal.matrix[band].indexOf(mode);
            if (idx === -1) this.bandModeModal.matrix[band].push(mode);
            else this.bandModeModal.matrix[band].splice(idx, 1);
        },

        async saveBandMode() {
            this.bandModeModal.saving = true;
            try {
                await this.apiFetch(`/admin/events/${this.bandModeModal.eventId}`, {
                    method: 'PATCH',
                    body: JSON.stringify({ allowed_band_modes: this.bandModeModal.matrix }),
                });
                this.bandModeModal.open = false;
            } catch (e) {
                this.bandModeModal.error = e.message;
            } finally {
                this.bandModeModal.saving = false;
            }
        },

        // ─── Planner / Reservations ──────────────────────────────────────────────

        lotwLoadEvent() {
            if (!this.lotwEvCache) {
                this.lotwEvCache = @js($events->keyBy('id'));
            }
            this.lotwForm = this.lotwEvCache[this.lotwEventId] ? { ...this.lotwEvCache[this.lotwEventId] } : {};
            this.lotwResult = '';
            this.lotwResultOk = false;
            this.lotwResultNeutral = false;
            this.lotwSaveMsg = '';
            this.lotwCertError = '';
        },

        async lotwSaveConfig() {
            this.lotwSaving = true;
            this.lotwSaveMsg = '';
            try {
                await this.apiFetch(`/admin/events/${this.lotwEventId}`, {
                    method: 'PATCH',
                    body: JSON.stringify({
                        lotw_callsign:      this.lotwForm.lotw_callsign,
                        lotw_username:      this.lotwForm.lotw_username,
                        lotw_password:      this.lotwForm.lotw_password,
                        lotw_cert_password: this.lotwForm.lotw_cert_password,
                    }),
                });
                this.lotwSaveMsg = 'Saved.';
            } catch (e) {
                alert(e.message);
            } finally {
                this.lotwSaving = false;
            }
        },

        async lotwUploadCert() {
            const file = this.$refs.lotwCertFile?.files?.[0];
            if (!file) { this.lotwCertError = 'Please select a .p12 file.'; return; }
            this.lotwCertError = '';
            this.lotwCertUploading = true;
            try {
                const form = new FormData();
                form.append('cert', file);
                form.append('_token', document.querySelector('meta[name=csrf-token]')?.content ?? '');
                const res = await fetch(`/admin/events/${this.lotwEventId}/lotw-cert`, { method: 'POST', body: form });
                if (!res.ok) throw new Error((await res.json()).message ?? 'Upload failed');
                const data = await res.json();
                this.lotwForm.lotw_cert_path = data.cert_path;
                if (this.lotwEvCache?.[this.lotwEventId]) {
                    this.lotwEvCache[this.lotwEventId].lotw_cert_path = data.cert_path;
                }
            } catch (e) {
                this.lotwCertError = e.message;
            } finally {
                this.lotwCertUploading = false;
            }
        },

        async lotwDeleteCert() {
            if (!confirm('{{ __('app.admin.deleteCertConfirm') }}')) return;
            try {
                await this.apiFetch(`/admin/events/${this.lotwEventId}/lotw-cert`, { method: 'DELETE', body: '{}' });
                this.lotwForm.lotw_cert_path = null;
                if (this.lotwEvCache?.[this.lotwEventId]) {
                    this.lotwEvCache[this.lotwEventId].lotw_cert_path = null;
                }
            } catch (e) {
                this.lotwCertError = e.message;
            }
        },

        async lotwSubmit() {
            this.lotwSubmitting = true;
            this.lotwResult = '';
            this.lotwResultOk = false;
            this.lotwResultNeutral = false;
            try {
                const data = await this.apiFetch(`/admin/events/${this.lotwEventId}/lotw-submit`, { method: 'POST', body: '{}' });
                if (data.nothing_to_sync) {
                    this.lotwResult = t.lotwAllSynced;
                    this.lotwResultNeutral = true;
                } else {
                    this.lotwResult = `✓ ${data.submitted} QSO(s) submitted. Synced at ${new Date(data.synced_at).toLocaleString()}`;
                    this.lotwResultOk = true;
                    this.lotwForm.lotw_last_sync_at = data.synced_at;
                }
            } catch (e) {
                this.lotwResult = e.message;
                this.lotwResultOk = false;
            } finally {
                this.lotwSubmitting = false;
            }
        },

        // ─── QRZ ─────────────────────────────────────────────────────────────────

        qrzLoadEvent() {
            const ev = @js($events->keyBy('id'));
            this.qrzForm = ev[this.qrzEventId] ? { ...ev[this.qrzEventId] } : {};
            this.qrzResult = '';
            this.qrzSaveMsg = '';
        },

        async qrzSaveConfig() {
            this.qrzSaving = true;
            this.qrzSaveMsg = '';
            try {
                await this.apiFetch(`/admin/events/${this.qrzEventId}`, {
                    method: 'PATCH',
                    body: JSON.stringify({ qrz_api_key: this.qrzForm.qrz_api_key }),
                });
                this.qrzSaveMsg = 'Saved.';
            } catch (e) {
                alert(e.message);
            } finally {
                this.qrzSaving = false;
            }
        },

        async qrzSubmit() {
            this.qrzSubmitting = true;
            this.qrzResult = '';
            try {
                const data = await this.apiFetch(`/admin/events/${this.qrzEventId}/qrz-submit`, { method: 'POST', body: '{}' });
                if (data.nothing_to_sync) {
                    this.qrzResult = t.qrzAllSynced;
                } else {
                    this.qrzResult = `✓ ${data.submitted} QSO(s) submitted. Synced at ${new Date(data.synced_at).toLocaleString()}`;
                }
                this.qrzResultOk = true;
                this.qrzForm.qrz_last_sync_at = data.synced_at;
            } catch (e) {
                this.qrzResult = e.message;
                this.qrzResultOk = false;
            } finally {
                this.qrzSubmitting = false;
            }
        },

        // ─── Sessions ────────────────────────────────────────────────────────────

        sessionsToggleEvent(id) {
            const idx = this.sessionsEventIds.indexOf(id);
            if (idx >= 0) { this.sessionsEventIds.splice(idx, 1); }
            else { this.sessionsEventIds.push(id); }
            this.sessionsLoad();
        },
        sessionsSelectAll() {
            this.sessionsEventIds = this._sessionsEventOptions.map(e => e.id);
            this.sessionsLoad();
        },
        sessionsSelectNone() {
            this.sessionsEventIds = [];
            this.sessionsData = [];
            this.sessionsGanttDays = [];
            this.sessionsGanttBands = [];
            this._sessionsGanttBarsCache = {};
        },

        async sessionsLoad() {
            this.sessionsData = [];
            this.sessionsGanttDays = [];
            this.sessionsGanttBands = [];
            this._sessionsGanttBarsCache = {};
            if (this.sessionsEventIds.length === 0) return;
            try {
                this.sessionsData = await this.apiFetch(`/admin/sessions?event_ids=${this.sessionsEventIds.join(',')}`);
                this.sessionsRebuildGantt();
            } catch (e) {
                alert(e.message);
            }
        },

        async sessionsForceEnd(s) {
            if (!confirm('{{ addslashes(__('app.session.forceEndConfirm')) }}')) return;
            try {
                await this.apiFetch(`/admin/sessions/${s.id}/force-end`, { method: 'POST', body: '{}' });
                await this.sessionsLoad();
            } catch (e) {
                alert(e.message);
            }
        },

        sessionsLiveDuration(isoStart) {
            const diff = Math.floor((Date.now() - new Date(isoStart).getTime()) / 1000);
            const h = String(Math.floor(diff / 3600)).padStart(2, '0');
            const m = String(Math.floor((diff % 3600) / 60)).padStart(2, '0');
            return `${h}:${m}`;
        },

        // ─── Sessions Gantt helpers ──────────────────────────────────────────────
        _GANTT_IARU: ['160m','80m','60m','40m','30m','20m','17m','15m','12m','10m','6m','2m','70cm','13cm'],
        _GANTT_COLORS: {
            CW:'#3b82f6', SSB:'#22c55e', USB:'#4ade80', LSB:'#10b981',
            FT8:'#9333ea', FT4:'#4f46e5', RTTY:'#f97316', PSK31:'#ec4899',
            DIGI:'#f43f5e', FM:'#14b8a6', AM:'#eab308',
        },

        sessionsRebuildGantt() {
            const daySet = new Set();
            for (const s of this.sessionsData) {
                daySet.add(new Date(s.started_at).toISOString().slice(0,10));
                const end = s.ended_at ? new Date(s.ended_at) : new Date();
                daySet.add(end.toISOString().slice(0,10));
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
        get sessionsFilterBands() {
            return [...new Set(this.sessionsData.map(s => s.band).filter(Boolean))].sort();
        },
        get sessionsFilterModes() {
            return [...new Set(this.sessionsData.map(s => s.mode).filter(Boolean))].sort();
        },
        get sessionsGanttSelectedDay() { return this.sessionsGanttDays[this.sessionsGanttDayIdx] || ''; },
        get sessionsGanttIsToday() { return this.sessionsGanttSelectedDay === new Date().toISOString().slice(0,10); },
        get sessionsGanttDateLabel() {
            if (!this.sessionsGanttSelectedDay) return '';
            const t = new Date().toISOString().slice(0,10);
            return this.sessionsGanttSelectedDay === t ? this.sessionsGanttSelectedDay + ' (today)' : this.sessionsGanttSelectedDay;
        },
        get sessionsGanttUsedModes() {
            const s = new Set(this.sessionsData.map(x => x.mode));
            return [...s].sort().map(m => [m, this._GANTT_COLORS[m] || '#9ca3af']);
        },

        sessionsGanttBack() {
            if (this.sessionsGanttDayIdx > 0) { this.sessionsGanttDayIdx--; this._sessionsGanttBarsCache = {}; }
        },
        sessionsGanttForward() {
            if (this.sessionsGanttDayIdx < this.sessionsGanttDays.length - 1) { this.sessionsGanttDayIdx++; this._sessionsGanttBarsCache = {}; }
        },

        sessionsGanttBars(band) {
            const key = this.sessionsGanttSelectedDay + ':' + band;
            if (!this._sessionsGanttBarsCache[key]) this._sessionsGanttBarsCache[key] = this._sessionsComputeBars(band);
            return this._sessionsGanttBarsCache[key];
        },

        sessionsGanttLaneCount(band) {
            const bars = this.sessionsGanttBars(band);
            if (bars.length === 0) return 1;
            return Math.max(...bars.map(b => b.lane)) + 1;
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
                    const left  = (cs - dayStart) / 86400000 * 100;
                    const width = Math.max((ce - cs) / 86400000 * 100, 0.4);
                    const t0 = new Date(s.started_at).toISOString().slice(11,16);
                    const t1 = s.active ? 'now' : new Date(s.ended_at).toISOString().slice(11,16);

                    return {
                        key: band + '-' + i + '-' + s.started_at_ms,
                        left, width, _cs: cs, _ce: ce,
                        color:   this._GANTT_COLORS[s.mode] || '#9ca3af',
                        label:   s.mode + ' ' + s.callsign + (s.event_callsign ? ' [' + s.event_callsign + ']' : ''),
                        tooltip: s.callsign + ' · ' + s.band + ' · ' + s.mode + ' · ' + (s.event_callsign || '') + ' • ' + t0 + '–' + t1 + ' UTC',
                        active:  s.active,
                        lane:    0,
                    };
                });

            // Assign lanes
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
            const map = {
                CW: 'bg-blue-500', SSB: 'bg-green-500', USB: 'bg-green-400',
                LSB: 'bg-emerald-500', FT8: 'bg-purple-500', FT4: 'bg-violet-500',
                RTTY: 'bg-orange-500', PSK31: 'bg-pink-500', DIGI: 'bg-rose-500',
                FM: 'bg-teal-500', AM: 'bg-yellow-500',
            };
            return map[mode] ?? 'bg-gray-400';
        },

        // ─── Admin Upload ────────────────────────────────────────────────────────

        openUploadModal() {
            this.uploadModal = {
                open: true,
                eventId: this.logsEventId || '',
                userId: '',
                forceOperator: false,
                saving: false,
                error: '',
                result: null,
            };
        },

        async submitAdminUpload() {
            const file = this.$refs.adminUploadFile?.files?.[0];
            const fileInput = this.$refs.adminUploadFile;
            if (!file) { this.uploadModal.error = 'Please select an ADIF file.'; return; }
            if (!this.uploadModal.eventId) { this.uploadModal.error = 'Please select an event.'; return; }
            if (!this.uploadModal.userId) { this.uploadModal.error = 'Please select an operator.'; return; }

            this.uploadModal.error = '';
            this.uploadModal.saving = true;
            this.uploadModal.result = null;

            try {
                const form = new FormData();
                form.append('file', file);
                form.append('event_id', this.uploadModal.eventId);
                form.append('user_id', this.uploadModal.userId);
                if (this.uploadModal.forceOperator) form.append('force_set_operator', '1');
                form.append('_token', document.querySelector('meta[name=csrf-token]')?.content ?? '');

                const res = await fetch('{{ route('dashboard.upload.store') }}', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    body: form,
                });

                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Upload failed');

                this.uploadModal.result = data;
                fileInput.value = ''; // Reset file input
                this.loadLogs();
            } catch (e) {
                this.uploadModal.error = e.message;
            } finally {
                this.uploadModal.saving = false;
            }
        },

        // ── Rejected QSOs ─────────────────────────────────────────────────
        async loadRejected() {
            this.rejectedLoading = true;
            this.rejectedSelected = [];
            try {
                const params = new URLSearchParams({ page: this.rejectedPage });
                if (this.rejectedFilter.event_id)      params.set('event_id',      this.rejectedFilter.event_id);
                if (this.rejectedFilter.user_id)       params.set('user_id',       this.rejectedFilter.user_id);
                if (this.rejectedFilter.date_from)     params.set('date_from',     this.rejectedFilter.date_from);
                if (this.rejectedFilter.date_to)       params.set('date_to',       this.rejectedFilter.date_to);
                if (this.rejectedFilter.status) params.set('status', this.rejectedFilter.status);
                if (this.rejectedFilter.reason) params.set('reason', this.rejectedFilter.reason);
                const res = await fetch(`{{ route('admin.rejected-qsos.index') }}?${params}`, {
                    headers: { 'Accept': 'application/json' },
                });
                this.rejectedData = await res.json();
            } catch (e) {
                console.error(e);
            } finally {
                this.rejectedLoading = false;
            }
        },

        get rejectedAllChecked() {
            return this.rejectedData.data.length > 0 &&
                   this.rejectedSelected.length === this.rejectedData.data.length;
        },

        toggleAllRejected() {
            if (this.rejectedAllChecked) {
                this.rejectedSelected = [];
            } else {
                this.rejectedSelected = this.rejectedData.data.map(r => r.id);
            }
        },

        async rejectedValidate() {
            if (!this.rejectedSelected.length) return;
            if (!confirm('Move ' + this.rejectedSelected.length + ' QSO(s) to operator logbook?')) return;
            try {
                await fetch('{{ route('admin.rejected-qsos.validate') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ ids: this.rejectedSelected }),
                });
                this.loadRejected();
            } catch (e) { console.error(e); }
        },

        async rejectedDelete() {
            if (!this.rejectedSelected.length) return;
            if (!confirm('Permanently delete ' + this.rejectedSelected.length + ' rejected QSO(s)?')) return;
            try {
                await fetch('{{ route('admin.rejected-qsos.destroy') }}', {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ ids: this.rejectedSelected }),
                });
                this.loadRejected();
            } catch (e) { console.error(e); }
        },

        reasonLabel(reason) {
            const map = {
                'VALID_qso_no_timeslot_no_conflict':              'No timeslot',
                'VALID_qso_session_wrong_band_mode':              'Wrong band/mode',
                'INVALID_qso_conflict_timeslot_another_operator': 'Slot conflict',
            };
            return map[reason] ?? (reason ?? '—').replace(/_/g, ' ');
        },

        // ─── Statistics ────────────────────────────────────────────────────────────
        async loadStats() {
            this.statsLoading = true;
            this.statsError = '';
            const eventId = this.statsEventId ? `?event_id=${this.statsEventId}` : '';
            const errors = [];

            const [bandModeRes, operatorsRes, activityRes] = await Promise.allSettled([
                this.apiFetch('{{ route('admin.stats.band-mode') }}' + eventId),
                this.apiFetch('{{ route('admin.stats.operators') }}' + eventId),
                this.apiFetch('{{ route('admin.stats.activity') }}' + eventId)
            ]);

            if (bandModeRes.status === 'fulfilled') {
                this.stats = bandModeRes.value;
            } else {
                errors.push('band/mode: ' + bandModeRes.reason);
                console.error('Stats band-mode failed:', bandModeRes.reason);
            }

            if (operatorsRes.status === 'fulfilled') {
                this.statsOperators = operatorsRes.value;
            } else {
                errors.push('operators: ' + operatorsRes.reason);
                console.error('Stats operators failed:', operatorsRes.reason);
            }

            if (activityRes.status === 'fulfilled') {
                this.statsActivity = activityRes.value;
            } else {
                errors.push('activity: ' + activityRes.reason);
                console.error('Stats activity failed:', activityRes.reason);
            }

            if (errors.length > 0) {
                this.statsError = 'Failed to load: ' + errors.join('; ');
            }

            this.statsLoading = false;
        },

        get statsTotalQsos() {
            return this.stats.totalQsos || 0;
        },

        // ─── Admin Logbook ───────────────────────────────────────────────
        async loadAdminLogbook() {
            this.adminLogbook.loading = true;
            try {
                const params = new URLSearchParams();
                params.set('page', this.adminLogbook.page);
                if (this.adminLogbook.eventId)   params.set('event_id', this.adminLogbook.eventId);
                if (this.adminLogbook.userId)     params.set('user_id', this.adminLogbook.userId);
                if (this.adminLogbook.dateFrom)   params.set('date_from', this.adminLogbook.dateFrom);
                if (this.adminLogbook.dateTo)     params.set('date_to', this.adminLogbook.dateTo);
                if (this.adminLogbook.call)       params.set('call', this.adminLogbook.call);
                if (this.adminLogbook.band)       params.set('band', this.adminLogbook.band);
                if (this.adminLogbook.mode)       params.set('mode', this.adminLogbook.mode);
                if (this.adminLogbook.dxccNumber) params.set('dxcc', this.adminLogbook.dxccNumber);

                const res = await this.apiFetch(`/admin/logbook?${params}`);
                this.adminLogbook.data         = res.data         ?? [];
                this.adminLogbook.current_page = res.current_page ?? 1;
                this.adminLogbook.last_page    = res.last_page    ?? 1;
                this.adminLogbook.total        = res.total        ?? 0;
            } catch (e) {
                console.error('Failed to load admin logbook:', e);
            } finally {
                this.adminLogbook.loading = false;
            }
        },

        async loadDxccCountries() {
            if (this.adminLogbook.dxccCountriesList.length > 0) return;
            try {
                this.adminLogbook.dxccCountriesList = await this.apiFetch('{{ route('admin.logbook.dxcc-countries') }}');
            } catch (e) {
                console.error('Failed to load DXCC countries:', e);
            }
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
                const qso = this.adminLogbook.data.find(q => q.id === this.qsoSwlModal.qsoId);
                if (qso) qso.swl_entries.push({ id: data.id, swl_call: data.call, rst_rcvd: this.qsoSwlModal.rst_rcvd || null, swl_name: this.qsoSwlModal.swl_name || null, swl_qth: this.qsoSwlModal.swl_qth || null, swl_country: null });
                this.qsoSwlModal.open = false;
            } catch (e) {
                this.qsoSwlModal.error = e.message || '{{ addslashes(__('app.logbook.saveError')) }}';
            }
            this.qsoSwlModal.saving = false;
        },

        // ─── SWL Cabrillo import ─────────────────────────────────────────────
        async uploadSwlCabrillo() {
            if (! this.swlImport.file) return;
            this.swlImport.loading = true;
            this.swlImport.error   = '';
            this.swlImport.result  = null;
            try {
                const fd = new FormData();
                fd.append('file', this.swlImport.file);
                fd.append('_token', document.querySelector('meta[name="csrf-token"]').content);
                if (this.swlImport.eventId) fd.append('event_id', this.swlImport.eventId);

                const res = await fetch('{{ route('admin.swl.cabrillo') }}', { method: 'POST', body: fd });
                const json = await res.json();
                if (! res.ok) {
                    this.swlImport.error = json.message ?? 'Upload failed.';
                } else {
                    this.swlImport.result = json;
                }
            } catch (e) {
                this.swlImport.error = e.message;
            } finally {
                this.swlImport.loading = false;
            }
        },

        // ─── Rejected SWL ────────────────────────────────────────────────────
        async loadRejectedSwl() {
            this.rejectedSwl.loading = true;
            try {
                const params = new URLSearchParams({ page: this.rejectedSwl.page });
                if (this.rejectedSwl.filter.event_id) params.set('event_id', this.rejectedSwl.filter.event_id);
                if (this.rejectedSwl.filter.swl_call) params.set('swl_call', this.rejectedSwl.filter.swl_call);
                if (this.rejectedSwl.filter.reason)   params.set('reason', this.rejectedSwl.filter.reason);
                const res  = await this.apiFetch(`{{ route('admin.rejected-swl.index') }}?${params}`);
                this.rejectedSwl.data         = res.data ?? [];
                this.rejectedSwl.total        = res.total ?? 0;
                this.rejectedSwl.current_page = res.current_page ?? 1;
                this.rejectedSwl.last_page    = res.last_page ?? 1;
                this.rejectedSwl.selected     = [];
                this.rejectedSwl.selectAll    = false;
            } catch (e) {
                console.error('loadRejectedSwl', e);
            } finally {
                this.rejectedSwl.loading = false;
            }
        },

        async approveRejectedSwl() {
            if (! this.rejectedSwl.selected.length) return;
            try {
                const res = await this.apiFetch('{{ route('admin.rejected-swl.approve') }}', {
                    method: 'POST',
                    body: JSON.stringify({ ids: this.rejectedSwl.selected }),
                });
                if (res.ok) this.loadRejectedSwl();
            } catch (e) {
                console.error('approveRejectedSwl', e);
            }
        },

        async dismissRejectedSwl() {
            if (! this.rejectedSwl.selected.length) return;
            try {
                const res = await this.apiFetch('{{ route('admin.rejected-swl.destroy') }}', {
                    method: 'DELETE',
                    body: JSON.stringify({ ids: this.rejectedSwl.selected }),
                });
                if (res.ok) this.loadRejectedSwl();
            } catch (e) {
                console.error('dismissRejectedSwl', e);
            }
        },

        async rescanRejectedSwl() {
            this.rejectedSwl.rescanMessage = '';
            try {
                const params = new URLSearchParams();
                if (this.rejectedSwl.filter.event_id) params.set('event_id', this.rejectedSwl.filter.event_id);
                const res = await this.apiFetch(`{{ route('admin.rejected-swl.rescan') }}?${params}`, { method: 'POST' });
                if (res.ok) {
                    this.rejectedSwl.rescanMessage = res.matched > 0
                        ? `${res.matched} {{ __('app.admin.rejectedSwl.rescanDone', [':count' => '']) }}`
                        : '{{ __('app.admin.rejectedSwl.rescanNone') }}';
                    this.loadRejectedSwl();
                }
            } catch (e) {
                console.error('rescanRejectedSwl', e);
            }
        },

        async linkRejectedSwl(entryId, qsoId) {
            try {
                const res = await this.apiFetch('{{ route('admin.rejected-swl.link') }}', {
                    method: 'POST',
                    body: JSON.stringify({ id: entryId, qso_id: qsoId }),
                });
                if (res.ok) this.loadRejectedSwl();
            } catch (e) {
                console.error('linkRejectedSwl', e);
            }
        },

        filterDxccSuggestions() {
            const q = this.adminLogbook.dxccQuery.toLowerCase().trim();
            const list = this.adminLogbook.dxccCountriesList;
            this.adminLogbook.dxccSuggestions = q
                ? list.filter(e => e.name.toLowerCase().includes(q)).slice(0, 20)
                : list.slice(0, 20);
            this.adminLogbook.dxccOpen = true;
        },

        selectDxcc(entity) {
            this.adminLogbook.dxccQuery  = entity.name;
            this.adminLogbook.dxccNumber = entity.dxcc;
            this.adminLogbook.dxccOpen   = false;
            this.adminLogbook.page       = 1;
            this.loadAdminLogbook();
        },

        clearDxcc() {
            this.adminLogbook.dxccQuery  = '';
            this.adminLogbook.dxccNumber = null;
            this.adminLogbook.dxccOpen   = false;
            this.adminLogbook.page       = 1;
            this.loadAdminLogbook();
        },

        // ─── Tools ──────────────────────────────────────────────────────
        async updateDxcc() {
            this.dxccUpdate.running = true;
            this.dxccUpdate.message = '';
            this.dxccUpdate.source  = '';
            this.dxccUpdate.error   = false;
            try {
                const data = await this.apiFetch('{{ route('admin.dxcc.update') }}', { method: 'POST' });
                this.dxccUpdate.message = data.message;
                this.dxccUpdate.source  = data.source ?? '';
                this.dxccUpdate.error   = false;
            } catch (e) {
                this.dxccUpdate.message = e.message;
                this.dxccUpdate.error   = true;
            } finally {
                this.dxccUpdate.running = false;
            }
        },

        // ─── Scheduled Tasks ─────────────────────────────────────────────
        async loadSchedule() {
            this.scheduleLoading = true;
            this.scheduleError   = '';
            try {
                this.scheduleTasks = await this.apiFetch('{{ route('admin.schedule.index') }}');
                this.scheduleLoaded = true;
            } catch (e) {
                this.scheduleError = e.message;
            } finally {
                this.scheduleLoading = false;
            }
        },
        scheduleStartEdit(task) {
            this.scheduleEditing   = task.id;
            this.scheduleEditError = '';
            this.scheduleEditForm  = {
                frequency:           task.frequency,
                time_of_day:         task.time_of_day ?? '00:00',
                weekly_day:          task.weekly_day  ?? 1,
                cron_expression:     task.cron_expression ?? '',
                enabled:             task.enabled,
                without_overlapping: task.without_overlapping,
                run_in_background:   task.run_in_background,
            };
        },
        scheduleCancelEdit() {
            this.scheduleEditing   = null;
            this.scheduleEditError = '';
        },
        async scheduleRunNow(task) {
            this.scheduleRunningId = task.id;
            try {
                await this.apiFetch(`/admin/schedule/${task.id}/run`, { method: 'POST' });
                // Refresh task list to show updated last_status / last_run
                this.scheduleLoaded = false;
                await this.loadSchedule();
            } catch (e) {
                alert(e.message);
            } finally {
                this.scheduleRunningId = null;
            }
        },
        async scheduleSaveEdit(task) {
            this.scheduleSaving    = true;
            this.scheduleEditError = '';
            try {
                const data = await this.apiFetch(`/admin/schedule/${task.id}`, {
                    method: 'PATCH',
                    body: JSON.stringify(this.scheduleEditForm),
                });
                const idx = this.scheduleTasks.findIndex(t => t.id === task.id);
                if (idx !== -1) {
                    Object.assign(this.scheduleTasks[idx], this.scheduleEditForm, {
                        human_frequency: data.human_frequency,
                        next_run:        data.next_run,
                    });
                }
                this.scheduleEditing = null;
            } catch (e) {
                this.scheduleEditError = e.message;
            } finally {
                this.scheduleSaving = false;
            }
        },
        async scheduleOpenCreate() {
            this.scheduleCreating    = true;
            this.scheduleCreateError = '';
            this.scheduleCreateForm  = { commandName: '', commandArgs: '', description: '', frequency: 'daily', time_of_day: '00:00', weekly_day: 1, cron_expression: '', enabled: true, without_overlapping: true, run_in_background: false };
            if (!this.scheduleCommandsLoaded) {
                try {
                    this.scheduleCommandGroups  = await this.apiFetch('{{ route('admin.schedule.commands') }}');
                    this.scheduleCommandsLoaded = true;
                } catch (e) {
                    this.scheduleCreateError = e.message;
                    return;
                }
            }
            await this.$nextTick();
            this._buildCommandSelect();
        },
        _buildCommandSelect() {
            const select = this.$refs.commandSelect;
            if (!select) return;
            // Remove everything after the placeholder option
            while (select.options.length > 1) select.remove(1);
            for (const group of this.scheduleCommandGroups) {
                const optgroup = document.createElement('optgroup');
                optgroup.label = group.group;
                for (const cmd of group.commands) {
                    const opt = new Option(cmd.name + ' — ' + cmd.description, cmd.name);
                    optgroup.appendChild(opt);
                }
                select.appendChild(optgroup);
            }
        },
        scheduleCancelCreate() {
            this.scheduleCreating    = false;
            this.scheduleCreateError = '';
        },
        async scheduleSubmitCreate() {
            this.scheduleCreateSaving = true;
            this.scheduleCreateError  = '';
            const args = this.scheduleCreateForm.commandArgs.trim();
            const command = this.scheduleCreateForm.commandName.trim() + (args ? ' ' + args : '');
            try {
                const task = await this.apiFetch('{{ route('admin.schedule.store') }}', {
                    method: 'POST',
                    body: JSON.stringify({ ...this.scheduleCreateForm, command }),
                });
                this.scheduleTasks.push(task);
                this.scheduleCreating = false;
            } catch (e) {
                this.scheduleCreateError = e.message;
            } finally {
                this.scheduleCreateSaving = false;
            }
        },
        async scheduleDeleteTask(task) {
            if (!confirm('{{ __('app.admin.scheduleConfirmDelete') }}')) return;
            try {
                await this.apiFetch(`/admin/schedule/${task.id}`, { method: 'DELETE' });
                this.scheduleTasks = this.scheduleTasks.filter(t => t.id !== task.id);
            } catch (e) {
                alert(e.message);
            }
        },

        // ─── Email Service ───────────────────────────────────────────────

        async loadMailConfig() {
            try {
                const data = await this.apiFetch('{{ route('admin.settings.show') }}');
                this.mailForm = {
                    mail_driver:       data.mail_driver ?? 'log',
                    mail_host:         data.mail_host ?? '',
                    mail_port:         data.mail_port ?? 587,
                    mail_encryption:   data.mail_encryption ?? 'tls',
                    mail_username:     data.mail_username ?? '',
                    mail_password:     data.mail_password ?? '',
                    mail_api_service:  data.mail_api_service ?? '',
                    mail_api_key:      data.mail_api_key ?? '',
                    mail_api_domain:   data.mail_api_domain ?? '',
                    mail_from_address: data.mail_from_address ?? '',
                    mail_from_name:    data.mail_from_name ?? '',
                };
                this.mailLoaded = true;
            } catch (e) {
                console.error('Failed to load mail config:', e);
            }
        },

        async saveMailConfig() {
            this.mailSaving = true;
            this.mailSaveMsg = '';
            this.mailSaveError = '';
            try {
                await this.apiFetch('{{ route('admin.settings.update') }}', {
                    method: 'PATCH',
                    body: JSON.stringify(this.mailForm),
                });
                this.mailSaveMsg = t.saved || 'Saved.';
            } catch (e) {
                this.mailSaveError = e.message;
            } finally {
                this.mailSaving = false;
            }
        },

        async sendTestEmail() {
            this.mailTesting = true;
            this.mailTestMsg = '';
            this.mailTestOk = false;
            try {
                const data = await this.apiFetch('{{ route('admin.settings.test-email') }}', {
                    method: 'POST',
                    body: JSON.stringify({ to: this.mailTestTo }),
                });
                this.mailTestMsg = data.message;
                this.mailTestOk = true;
            } catch (e) {
                this.mailTestMsg = e.message;
                this.mailTestOk = false;
            } finally {
                this.mailTesting = false;
            }
        },

        // ─── Backup ──────────────────────────────────────────────────────

        async loadBackups() {
            try {
                const data = await this.apiFetch('{{ route('admin.backup.list') }}');
                this.backups = data.backups;
            } catch (e) { console.error(e); }
        },

        async createBackup() {
            this.backupCreating = true;
            try {
                const data = await this.apiFetch('{{ route('admin.backup.create') }}', { method: 'POST' });
                this.backupLast = data.filename;
                await this.loadBackups();
            } catch (e) { alert(e.message); }
            finally { this.backupCreating = false; }
        },

        async deleteBackup(filename) {
            if (!confirm('Delete ' + filename + '?')) return;
            try {
                await this.apiFetch('{{ url('admin/backup/delete') }}/' + encodeURIComponent(filename), { method: 'POST' });
                await this.loadBackups();
            } catch (e) { alert(e.message); }
        },

        async createUsersBackup() {
            this.usersBackupCreating = true;
            try {
                const data = await this.apiFetch('{{ route('admin.backup.users.create') }}', { method: 'POST' });
                this.usersBackupLast = data.filename;
            } catch (e) { alert(e.message); }
            finally { this.usersBackupCreating = false; }
        },

        async createEventBackup() {
            if (!this.eventBackupId) return;
            this.eventBackupCreating = true;
            try {
                const data = await this.apiFetch('{{ route('admin.backup.events.create') }}', {
                    method: 'POST',
                    body: JSON.stringify({ event_id: this.eventBackupId })
                });
                this.eventBackupLast = data.filename;
                await this.loadBackups();
            } catch (e) { alert(e.message); }
            finally { this.eventBackupCreating = false; }
        },

        async restoreBackup(filename, scope) {
            let force = false;
            if (scope === 'event') {
                const msg = 'Restore event backup "' + filename + '"?\n\nIf the event slug already exists on this system, it will be replaced (all its data deleted first).\n\nClick OK to restore (replacing existing), Cancel to abort.';
                if (!confirm(msg)) return;
                force = true;
            } else {
                if (!confirm('{{ __('app.admin.confirmRestore') }}')) return;
            }
            try {
                const url = '{{ url('admin/backup/restore') }}/' + encodeURIComponent(filename);
                const body = scope === 'event' ? JSON.stringify({ force }) : '{}';
                const data = await this.apiFetch(url, { method: 'POST', body });
                let msg = '{{ __('app.admin.restoreSuccess') }}';
                if (data.summary) {
                    const s = data.summary;
                    const parts = [];
                    if (s.users_created   != null) parts.push('Created: ' + s.users_created + ' users');
                    if (s.users_replaced  != null) parts.push('Updated: ' + s.users_replaced + ' users');
                    if (s.uploaders       != null) parts.push('Uploaders: ' + s.uploaders);
                    if (s.reservations    != null) parts.push('Reservations: ' + s.reservations);
                    if (s.awards          != null) parts.push('Awards: ' + s.awards);
                    if (s.logs_imported   != null) parts.push('Logs: ' + s.logs_imported);
                    if (s.qsos_imported   != null) parts.push('QSOs: ' + s.qsos_imported);
                    if (s.sessions_imported != null) parts.push('Sessions: ' + s.sessions_imported);
                    if (s.skipped         != null && s.skipped > 0) parts.push('Skipped: ' + s.skipped);
                    if (parts.length) msg += '\n\n' + parts.join('\n');
                    if (s.warnings && s.warnings.length) msg += '\n\nWarnings:\n' + s.warnings.join('\n');
                }
                alert(msg);
                await this.loadBackups();
            } catch (e) { alert(e.message); }
        },

        async uploadAndRestore() {
            const file = this.$refs.uploadBackupFile?.files?.[0];
            if (!file) { alert('{{ __('app.admin.selectBackupFile') }}'); return; }
            this.backupUploading = true;
            try {
                const form = new FormData();
                form.append('backup', file);
                const data = await this.apiFetch('{{ route('admin.backup.upload-restore') }}', {
                    method: 'POST',
                    body: form,
                });
                let msg = '{{ __('app.admin.restoreSuccess') }}';
                if (data.summary) {
                    const s = data.summary;
                    const parts = [];
                    if (s.users_created   != null) parts.push('Created: ' + s.users_created + ' users');
                    if (s.users_replaced  != null) parts.push('Updated: ' + s.users_replaced + ' users');
                    if (s.uploaders       != null) parts.push('Uploaders: ' + s.uploaders);
                    if (s.reservations    != null) parts.push('Reservations: ' + s.reservations);
                    if (s.awards          != null) parts.push('Awards: ' + s.awards);
                    if (s.logs_imported   != null) parts.push('Logs: ' + s.logs_imported);
                    if (s.qsos_imported   != null) parts.push('QSOs: ' + s.qsos_imported);
                    if (s.sessions_imported != null) parts.push('Sessions: ' + s.sessions_imported);
                    if (s.skipped         != null && s.skipped > 0) parts.push('Skipped: ' + s.skipped);
                    if (parts.length) msg += '\n\n' + parts.join('\n');
                    if (s.warnings && s.warnings.length) msg += '\n\nWarnings:\n' + s.warnings.join('\n');
                }
                alert(msg);
                this.$refs.uploadBackupFile.value = '';
                await this.loadBackups();
            } catch (e) { alert(e.message); }
            finally { this.backupUploading = false; }
        },

        // ─── Uploaders modal ─────────────────────────────────────────────

        async openUploaders(eventId, callsign) {
            this.uploadersModal.open = true;
            this.uploadersModal.eventId = eventId;
            this.uploadersModal.callsign = callsign;
            this.uploadersModal.newCallsign = '';
            this.uploadersModal.error = '';
            try {
                this.uploadersModal.list = await this.apiFetch(`/admin/events/${eventId}/uploaders`);
            } catch (e) {
                this.uploadersModal.error = e.message;
            }
        },

        async addUploader() {
            const q = this.uploadersModal.newCallsign.trim();
            if (!q) return;
            this.uploadersModal.saving = true;
            this.uploadersModal.error = '';
            try {
                const added = await this.apiFetch(
                    `{{ url('admin/events') }}/${this.uploadersModal.eventId}/uploaders`,
                    { method: 'POST', body: JSON.stringify({ callsign: q }) }
                );
                this.uploadersModal.list.push(added);
                this.uploadersModal.newCallsign = '';
                this.uploadersModal.suggestions = [];
            } catch (e) {
                this.uploadersModal.error = e.message;
            } finally {
                this.uploadersModal.saving = false;
            }
        },

        async searchUploaderCallsigns() {
            const q = this.uploadersModal.newCallsign.trim();
            if (q.length < 1) { this.uploadersModal.suggestions = []; return; }
            try {
                const all = await this.apiFetch(`/admin/users/search?q=${encodeURIComponent(q)}`);
                const existing = this.uploadersModal.list.map(u => u.callsign);
                this.uploadersModal.suggestions = all.filter(s => !existing.includes(s));
            } catch {
                this.uploadersModal.suggestions = [];
            }
        },

        selectUploader(callsign) {
            this.uploadersModal.newCallsign = callsign;
            this.uploadersModal.suggestions = [];
            this.addUploader();
        },

        async removeUploader(u) {
            if (!confirm(`${t.remove} ${u.callsign}?`)) return;
            try {
                await this.apiFetch(`/admin/uploaders/${u.id}`, { method: 'DELETE' });
                this.uploadersModal.list = this.uploadersModal.list.filter(x => x.id !== u.id);
            } catch (e) {
                alert(e.message);
            }
        },

        // ─── Inline event row (called via eventRow() below) ──────────────────────

        confirmDelete(id, callsign) {
            if (!confirm(t.confirmDeleteEvent.replace(':callsign', callsign))) return;
            this.apiFetch(`/admin/events/${id}`, { method: 'DELETE' })
                .then(() => window.location.reload())
                .catch(e => alert(e.message));
        },

        // ─── Diploma template modal ─────────────────────────────────────────────

        async openDiploma(eventId, callsign) {
            this.diplomaModal = {
                open: true, eventId, callsign, hasTemplate: false,
                saving: false, simulating: false, error: '',
                fields: [], mapping: [],
                fieldsLoading: true, fieldsError: '', mappingSaving: false,
                fonts: [], fontUploading: false, fontError: '',
                // Event-level typography
                font: '', spacing: '', color: '', offsetX: 0, offsetY: 0,
            };

            this.loadFonts();

            try {
                const event = await this.apiFetch(`/admin/events/${eventId}`);
                const hasTemplate = !!event.diploma_pdf_path;
                
                this.diplomaModal.hasTemplate = hasTemplate;
                this.diplomaModal.font         = event.diploma_font    ?? '';
                this.diplomaModal.spacing      = event.diploma_font_spacing ?? '';
                this.diplomaModal.color        = event.diploma_font_color   ?? '';
                this.diplomaModal.offsetX      = event.diploma_offset_x ?? 0;
                this.diplomaModal.offsetY      = event.diploma_offset_y ?? 0;

                if (hasTemplate) {
                    await this.loadDiplomaFields();
                }
            } catch (e) {
                this.diplomaModal.error = 'Failed to load event data: ' + e.message;
            } finally {
                this.diplomaModal.fieldsLoading = false;
            }
        },

        async loadFonts() {
            try {
                const data = await this.apiFetch('/admin/fonts');
                const saved = this.diplomaModal.font;
                this.diplomaModal.fonts = data.fonts ?? [];
                // Re-apply the saved font after options are added to the DOM
                // so the browser's select element picks up the correct option.
                if (saved) {
                    this.diplomaModal.font = '';
                    this.$nextTick(() => { this.diplomaModal.font = saved; });
                }
            } catch (_) {}
        },

        async uploadFont() {
            const file = this.$refs.fontFile?.files?.[0];
            if (!file) return;
            this.diplomaModal.fontUploading = true;
            this.diplomaModal.fontError = '';
            const fd = new FormData();
            fd.append('font', file);
            fd.append('_token', document.querySelector('meta[name="csrf-token"]').content);
            try {
                const res = await fetch('/admin/fonts', { method: 'POST', body: fd });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error ?? 'Upload failed');
                this.diplomaModal.fonts.push(data);
                this.$refs.fontFile.value = '';
            } catch (e) {
                this.diplomaModal.fontError = e.message;
            } finally {
                this.diplomaModal.fontUploading = false;
            }
        },

        async deleteFont(slug) {
            if (!confirm('{{ __('app.admin.removeFont') }}?')) return;
            try {
                await this.apiFetch(`/admin/fonts/${slug}`, { method: 'DELETE' });
                this.diplomaModal.fonts = this.diplomaModal.fonts.filter(f => f.slug !== slug);
            } catch (e) {
                this.diplomaModal.fontError = e.message;
            }
        },

        async loadDiplomaFields() {
            this.diplomaModal.fieldsLoading = true;
            this.diplomaModal.fieldsError   = '';
            try {
                const data = await this.apiFetch(`/admin/events/${this.diplomaModal.eventId}/diploma-fields`);
                this.diplomaModal.fields = (data.fields ?? []).map(
                    f => typeof f === 'string' ? {name: f, x: 0, y: 0, w: 0, h: 0} : f
                );
                const existing = Array.isArray(data.mapping) && data.mapping.length && data.mapping[0]?.pdf_field
                    ? data.mapping : [];
                if (this.diplomaModal.fields.length > 0) {
                    this.diplomaModal.mapping = this.diplomaModal.fields.map(fieldInfo => {
                        const found = existing.find(m => m.pdf_field === fieldInfo.name);
                        const base  = { pdf_field: fieldInfo.name, system_value: '', format: 'd.m.Y', content: '',
                                        align: 'L', size: '', x: fieldInfo.x, y: fieldInfo.y, w: fieldInfo.w, h: fieldInfo.h };
                        if (found) return { ...base, ...found, x: fieldInfo.x, y: fieldInfo.y, w: fieldInfo.w, h: fieldInfo.h };
                        return base;
                    });
                } else {
                    this.diplomaModal.mapping = existing;
                }
            } catch (e) {
                this.diplomaModal.fieldsError = e.message;
            } finally {
                this.diplomaModal.fieldsLoading = false;
            }
        },

        async uploadTemplate() {
            const file = this.$refs.templateFile?.files?.[0];
            if (!file) { this.diplomaModal.error = 'Select a file'; return; }
            this.diplomaModal.saving = true;
            this.diplomaModal.error  = '';
            try {
                const fd = new FormData();
                fd.append('template', file);
                fd.append('_token', document.querySelector('meta[name="csrf-token"]').content);
                const res = await fetch(`/admin/events/${this.diplomaModal.eventId}/diploma-template`, { method: 'POST', body: fd });
                if (!res.ok) throw new Error((await res.json()).message ?? 'Upload failed');
                this.diplomaModal.hasTemplate = true;
                await this.loadDiplomaFields();
            } catch (e) {
                this.diplomaModal.error = e.message;
            } finally {
                this.diplomaModal.saving = false;
            }
        },

        async deleteTemplate() {
            if (!confirm('{{ __('app.admin.removeTemplate') }}?')) return;
            try {
                await this.apiFetch(`/admin/events/${this.diplomaModal.eventId}/diploma-template`, { method: 'DELETE' });
                this.diplomaModal.hasTemplate = false;
                this.diplomaModal.fields      = [];
                this.diplomaModal.mapping     = [];
            } catch (e) {
                this.diplomaModal.error = e.message;
            }
        },

        async simulateDiploma() {
            // First save current mapping so the simulation reflects latest changes
            await this.saveDiplomaMapping();

            this.diplomaModal.simulating = true;
            this.diplomaModal.error = '';
            try {
                const res = await fetch(`/admin/events/${this.diplomaModal.eventId}/diploma-simulate`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
                    },
                });

                if (!res.ok) throw new Error((await res.json()).message ?? 'Simulation failed');

                const blob = await res.blob();
                const url = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = `simulation_${this.diplomaModal.callsign}.pdf`;
                document.body.appendChild(a);
                a.click();
                a.remove();
                window.URL.revokeObjectURL(url);
            } catch (e) {
                this.diplomaModal.error = e.message;
            } finally {
                this.diplomaModal.simulating = false;
            }
        },

        async saveDiplomaMapping() {
            this.diplomaModal.mappingSaving = true;
            this.diplomaModal.fieldsError   = '';
            try {
                await this.apiFetch(`/admin/events/${this.diplomaModal.eventId}`, {
                    method: 'PATCH',
                    body: JSON.stringify({
                        diploma_pdf_mapping: this.diplomaModal.mapping,
                        diploma_font:        this.diplomaModal.font,
                        diploma_font_spacing:this.diplomaModal.spacing,
                        diploma_font_color:  this.diplomaModal.color,
                        diploma_offset_x:    this.diplomaModal.offsetX,
                        diploma_offset_y:    this.diplomaModal.offsetY,
                    }),
                });
            } catch (e) {
                this.diplomaModal.fieldsError = e.message;
            } finally {
                this.diplomaModal.mappingSaving = false;
            }
        },
    };
}

function eventRow(id, original) {
    return {
        editing: false,
        saving: false,
        dxccLooking: false,
        form: { ...original },
        resetForm() { this.form = { ...original }; },
        async lookupDxccFromCallsign() {
            const callsign = (this.form.callsign || '').trim();
            if (!callsign) return;
            this.dxccLooking = true;
            try {
                const res = await fetch(`{{ route('admin.dxcc.lookup') }}?callsign=${encodeURIComponent(callsign)}`, {
                    headers: { 'Accept': 'application/json' },
                });
                if (!res.ok) { alert((await res.json()).error ?? 'DXCC not found'); return; }
                const data = await res.json();
                this.form.home_dxcc      = data.dxcc ?? null;
                this.form.home_continent = data.cont ?? null;
            } catch (e) {
                alert('DXCC lookup failed.');
            } finally {
                this.dxccLooking = false;
            }
        },
        async save(id) {
            this.saving = true;
            try {
                const data = await fetch(`/admin/events/${id}`, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
                    },
                    body: JSON.stringify(this.form),
                });
                if (!data.ok) throw new Error((await data.json()).message ?? 'Error');
                window.location.reload();
            } catch (e) {
                alert(e.message);
                this.saving = false;
                this.editing = false;
            }
        },
    };
}
</script>
@endpush
