<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsMailConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_ssl_encryption_is_mapped_to_smtps_for_runtime_config(): void
    {
        Setting::instance()->update([
            'mail_driver' => 'smtp',
            'mail_host' => 'smtp.example.test',
            'mail_port' => 465,
            'mail_encryption' => 'ssl',
            'mail_username' => 'operator',
            'mail_password' => 'secret',
        ]);

        (new AppServiceProvider($this->app))->boot();

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
    }

    public function test_tls_encryption_is_mapped_to_smtp_for_runtime_config(): void
    {
        Setting::instance()->update([
            'mail_driver' => 'smtp',
            'mail_host' => 'smtp.example.test',
            'mail_port' => 587,
            'mail_encryption' => 'tls',
            'mail_username' => 'operator',
            'mail_password' => 'secret',
        ]);

        (new AppServiceProvider($this->app))->boot();

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));
    }
}
