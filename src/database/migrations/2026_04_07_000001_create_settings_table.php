<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();

            // Mail driver: smtp, mailgun, postmark, resend, ses, log, disabled
            $table->string('mail_driver', 20)->default('log');

            // SMTP settings
            $table->string('mail_host')->nullable();
            $table->unsignedSmallInteger('mail_port')->nullable();
            $table->string('mail_encryption', 10)->nullable(); // null, tls, ssl
            $table->string('mail_username')->nullable();
            $table->text('mail_password')->nullable(); // encrypted via model cast

            // API service settings
            $table->string('mail_api_service', 20)->nullable(); // mailgun, postmark, resend, ses
            $table->text('mail_api_key')->nullable(); // encrypted via model cast
            $table->string('mail_api_domain')->nullable(); // e.g. Mailgun domain

            // From address
            $table->string('mail_from_address')->nullable();
            $table->string('mail_from_name')->nullable();

            $table->timestamps();
        });

        // Seed single settings row with current defaults
        DB::table('settings')->insert([
            'mail_driver'       => config('mail.default', 'log'),
            'mail_host'         => config('mail.mailers.smtp.host'),
            'mail_port'         => config('mail.mailers.smtp.port'),
            'mail_encryption'   => config('mail.mailers.smtp.scheme'),
            'mail_username'     => config('mail.mailers.smtp.username'),
            'mail_from_address' => config('mail.from.address'),
            'mail_from_name'    => config('mail.from.name'),
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
