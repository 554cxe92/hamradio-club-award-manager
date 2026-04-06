@extends('layouts.app')
@section('title', __('app.auth.changePassword'))

@section('content')
<div class="min-h-full flex items-center justify-center py-16 px-4">
    <div class="w-full max-w-sm">

        <h1 class="text-2xl font-bold text-gray-900 text-center mb-2">{{ __('app.auth.changePassword') }}</h1>
        @if(auth()->user()?->must_change_password)
            <p class="text-sm text-yellow-700 bg-yellow-50 border border-yellow-200 rounded-md p-3 text-center mb-6">
                You must set a new password before continuing.
            </p>
        @else
            <p class="text-sm text-gray-500 text-center mb-8">&nbsp;</p>
        @endif

        <form method="POST" action="{{ route('auth.change-password.update') }}" class="bg-white rounded-xl shadow-sm border border-gray-200 p-8 space-y-5">
            @csrf
            @method('PATCH')

            <div>
                <label for="current_password" class="block text-sm font-medium text-gray-700 mb-1">{{ __('app.auth.currentPassword') }}</label>
                <input id="current_password" name="current_password" type="password" autocomplete="current-password" required
                       class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm
                              focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent
                              @error('current_password') border-red-400 @enderror">
                @error('current_password')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>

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
                {{ __('app.auth.changePassword') }}
            </button>
        </form>

    </div>
</div>
@endsection
