@extends('layouts.app')
@section('title', __('app.profile.title'))

@section('content')
<div class="max-w-2xl mx-auto px-4 py-12">
    <a href="{{ route('dashboard.index') }}" class="text-blue-600 hover:underline text-sm mb-6 inline-block">
        {{ __('app.profile.backToDashboard') }}
    </a>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-6 py-5 border-b border-gray-100">
            <h1 class="text-xl font-bold text-gray-900">{{ __('app.profile.title') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('app.profile.subtitle') }}</p>
        </div>

        <form action="{{ route('dashboard.profile.update') }}" method="POST" class="px-6 py-8 space-y-6">
            @csrf
            @method('PATCH')

            @if($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-800 rounded-md p-4 text-sm">
                    <ul class="list-disc list-inside">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Callsign --}}
            <div>
                <label for="callsign" class="block text-sm font-semibold text-gray-700 mb-1">
                    {{ __('app.profile.callsign') }}
                </label>
                <input type="text" id="callsign" name="callsign" required
                       value="{{ is_string($v = old('callsign', $user->callsign())) ? $v : '' }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 uppercase">
                <p class="mt-1.5 text-xs text-gray-500">{{ __('app.profile.callsignDesc') }}</p>
            </div>

            {{-- Name --}}
            <div>
                <label for="name" class="block text-sm font-semibold text-gray-700 mb-1">
                    {{ __('app.profile.name') }}
                </label>
                <input type="text" id="name" name="name" maxlength="128"
                       value="{{ is_string($v = old('name', $user->name)) ? $v : '' }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500">
                <p class="mt-1.5 text-xs text-gray-500">{{ __('app.profile.nameDesc') }}</p>
            </div>

            {{-- Email --}}
            <div>
                <label for="email" class="block text-sm font-semibold text-gray-700 mb-1">
                    {{ __('app.profile.email') }}
                </label>
                <input type="email" id="email" name="email" maxlength="191"
                       value="{{ is_string($v = old('email', $user->email)) ? $v : '' }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500">
                <p class="mt-1.5 text-xs text-gray-500">{{ __('app.profile.emailDesc') }}</p>
            </div>

            <div class="pt-4 flex items-center justify-between gap-4">
                <a href="{{ route('auth.change-password') }}" class="text-sm text-blue-600 hover:underline">
                    {{ __('app.auth.changePassword') }} →
                </a>
                <button type="submit"
                        class="px-5 py-2.5 bg-blue-700 text-white font-semibold rounded-md hover:bg-blue-800 transition">
                    {{ __('app.profile.saveChanges') }}
                </button>
            </div>
        </form>
    </div>

    {{-- Reset Awards --}}
    <div class="mt-8 bg-white rounded-xl border border-red-100 shadow-sm overflow-hidden">
        <div class="px-6 py-5 border-b border-red-50">
            <h2 class="text-lg font-bold text-gray-900">{{ __('app.profile.dangerZone') }}</h2>
            <p class="text-sm text-gray-500 mt-1">{{ __('app.profile.dangerSubtitle') }}</p>
        </div>
        <div class="px-6 py-6">
            <div class="flex items-start gap-4">
                <div class="flex-1">
                    <h3 class="text-sm font-semibold text-gray-900">{{ __('app.profile.resetAwards') }}</h3>
                    <p class="text-sm text-gray-500 mt-1">{{ __('app.profile.resetAwardsDesc') }}</p>
                </div>
                <form action="{{ route('dashboard.profile.regenerate') }}" method="POST" onsubmit="return confirm('{{ __('app.profile.confirmReset') }}')">
                    @csrf
                    <button type="submit" class="px-4 py-2 border border-red-200 text-red-700 text-sm font-medium rounded-md hover:bg-red-50 transition">
                        {{ __('app.profile.resetBtn') }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
