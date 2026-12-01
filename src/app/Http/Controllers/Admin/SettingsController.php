<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class SettingsController extends Controller
{
    public function show(): JsonResponse
    {
        $s = Setting::instance();
        $data = $s->toArray();
        $data['mail_encryption'] = $this->normalizeMailEncryptionForUi($s->mail_encryption);

        // Mask sensitive fields
        $data['mail_password'] = $s->mail_password ? '••••••••' : '';
        $data['mail_api_key']  = $s->mail_api_key  ? '••••••••' : '';

        return response()->json($data);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mail_driver'       => ['required', 'string', 'in:smtp,mailgun,postmark,resend,ses,log,disabled'],
            'mail_host'         => ['nullable', 'string', 'max:255'],
            'mail_port'         => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail_encryption'   => ['nullable', 'string', 'in:tls,ssl,smtp,smtps'],
            'mail_username'     => ['nullable', 'string', 'max:255'],
            'mail_password'     => ['nullable', 'string', 'max:255'],
            'mail_api_service'  => ['nullable', 'string', 'in:mailgun,postmark,resend,ses'],
            'mail_api_key'      => ['nullable', 'string', 'max:500'],
            'mail_api_domain'   => ['nullable', 'string', 'max:255'],
            'mail_from_address' => ['nullable', 'email:rfc,strict', 'max:255'],
            'mail_from_name'    => ['nullable', 'string', 'max:255'],
        ]);

        // Do not overwrite secrets if the masked placeholder was sent back
        if (($data['mail_password'] ?? '') === '••••••••') {
            unset($data['mail_password']);
        }
        if (($data['mail_api_key'] ?? '') === '••••••••') {
            unset($data['mail_api_key']);
        }
        if (array_key_exists('mail_encryption', $data)) {
            $data['mail_encryption'] = $this->normalizeMailEncryptionForStorage($data['mail_encryption']);
        }

        $s = Setting::instance();
        $s->update($data);

        return response()->json($s->fresh());
    }

    public function testEmail(Request $request): JsonResponse
    {
        $data = $request->validate([
            'to' => ['required', 'email:rfc,strict'],
        ]);

        try {
            Mail::raw(
                'This is a test email from ' . config('app.name') . '. If you see this, your email configuration is working correctly.',
                function ($message) use ($data) {
                    $message->to($data['to'])
                            ->subject('Test Email — ' . config('app.name'));
                }
            );

            return response()->json(['message' => 'Test email sent successfully.']);
        } catch (\Throwable $e) {
            report($e);

            // Admin-only diagnostic: the mailer's message (e.g. "Connection refused",
            // "Failed to authenticate on SMTP server …") is what the admin needs to fix
            // the mail settings, so it is shown deliberately.
            return response()->json(['message' => 'Failed to send: ' . $e->getMessage()], 422);
        }
    }

    private function normalizeMailEncryptionForUi(?string $value): ?string
    {
        return match ($value) {
            'smtps', 'ssl' => 'ssl',
            'smtp', 'tls'  => 'tls',
            default        => $value,
        };
    }

    private function normalizeMailEncryptionForStorage(?string $value): ?string
    {
        return match ($value) {
            'smtps', 'ssl' => 'ssl',
            'smtp', 'tls'  => 'tls',
            default        => $value,
        };
    }
}
