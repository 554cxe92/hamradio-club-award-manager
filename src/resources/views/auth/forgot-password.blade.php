@extends('layouts.app')
@section('title', __('app.auth.resetPassword'))

@section('content')
<div class="min-h-full flex items-center justify-center py-16 px-4">
    <div class="w-full max-w-sm">

        <h1 class="text-2xl font-bold text-gray-900 text-center mb-2">{{ __('app.auth.resetPassword') }}</h1>
        <p class="text-sm text-gray-500 text-center mb-8">{{ __('app.auth.resetPasswordDesc') }}</p>

        <form method="POST" action="{{ route('auth.forgot-password.store') }}" class="bg-white rounded-xl shadow-sm border border-gray-200 p-8 space-y-5">
            @csrf

            @if(session('status'))
                <div class="bg-green-50 border border-green-200 text-green-800 rounded-md p-3 text-sm">
                    {{ session('status') }}
                </div>
            @endif

            <div>
                <label for="callsign" class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.auth.callsign') }}</label>
                <input id="callsign" name="callsign" type="text" autocomplete="username" required
                       value="{{ is_string($v = old('callsign')) ? $v : '' }}"
                       placeholder="e.g. HB9VC"
                       class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm uppercase tracking-widest
                              focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent
                              @error('callsign') border-red-400 @enderror">
                @error('callsign')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit"
                    class="w-full bg-blue-700 hover:bg-blue-800 text-white rounded-md py-2.5 text-sm font-semibold transition">
                {{ __('app.auth.sendResetLink') }}
            </button>

            <p class="text-center text-sm text-gray-500">
                <a href="{{ route('auth.login') }}" class="text-blue-700 hover:underline">{{ __('app.auth.backToSignIn') }}</a>
            </p>
        </form>

    </div>
</div>
@endsection
