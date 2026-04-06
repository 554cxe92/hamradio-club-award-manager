<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="font-family: sans-serif; color: #1f2937; background: #f9fafb; padding: 40px 0;">
    <div style="max-width: 480px; margin: 0 auto; background: white; border-radius: 8px; border: 1px solid #e5e7eb; padding: 40px;">

        <h1 style="font-size: 20px; font-weight: 700; margin-top: 0;">{{ __('app.email.resetTitle') }}</h1>

        <p>{{ __('app.email.hi') }} <strong>{{ $callsign }}</strong>,</p>

        <p>{{ __('app.email.resetBody', ['app' => config('app.name')]) }}<br>
           {!! __('app.email.resetExpiry') !!}</p>

        <p style="text-align: center; margin: 32px 0;">
            <a href="{{ $resetUrl }}"
               style="background: #1d4ed8; color: white; text-decoration: none; padding: 12px 28px; border-radius: 6px; font-weight: 600; font-size: 14px;">
                {{ __('app.email.resetBtn') }}
            </a>
        </p>

        <p style="font-size: 12px; color: #6b7280;">
            {{ __('app.email.resetIgnore') }}<br>
            {{ __('app.email.link') }} <a href="{{ $resetUrl }}" style="color: #1d4ed8;">{{ $resetUrl }}</a>
        </p>

        <hr style="border: none; border-top: 1px solid #e5e7eb; margin: 24px 0;">
        <p style="font-size: 11px; color: #9ca3af; margin: 0;">
            {{ config('app.name') }} · {{ env('CLUB_NAME', 'RACS Radioclub') }}
        </p>
    </div>
</body>
</html>
