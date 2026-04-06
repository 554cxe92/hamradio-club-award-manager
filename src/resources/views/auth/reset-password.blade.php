@extends('layouts.app')
@section('title', __('app.auth.setNewPassword'))

@section('content')
<div class="min-h-full flex items-center justify-center py-16 px-4">
    <div class="w-full max-w-sm">

        <h1 class="text-2xl font-bold text-gray-900 text-center mb-8">{{ __('app.auth.setNewPassword') }}</h1>

        <form method="POST" action="{{ route('auth.reset-password.store') }}" class="bg-white rounded-xl shadow-sm border border-gray-200 p-8 space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            @error('token')
                <div class="bg-red-50 border border-red-200 text-red-700 rounded-md p-3 text-sm">{{ $message }}</div>
            @enderror

            <div>
                <label for="password" class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.auth.newPassword') }}</label>
                <input id="password" name="password" type="password" autocomplete="new-password" required
                       class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm
                              focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent
                              @error('password') border-red-400 @enderror">
                <p class="mt-1 text-xs text-gray-400">{{ __('app.auth.passwordStrengthHint') }}</p>
                @error('password')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.auth.confirmNewPassword') }}</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required
                       class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm
                              focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
            </div>

            <button type="submit"
                    class="w-full bg-blue-700 hover:bg-blue-800 text-white rounded-md py-2.5 text-sm font-semibold transition">
                {{ __('app.auth.setNewPassword') }}
            </button>
        </form>

    </div>
</div>
@endsection
