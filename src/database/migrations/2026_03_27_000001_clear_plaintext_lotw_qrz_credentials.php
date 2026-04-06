<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Clear plain-text LoTW and QRZ credentials.
     *
     * These columns now use Laravel's 'encrypted' cast. Any existing plain-text
     * values would cause a DecryptException on read, so we null them out here.
     * Credentials must be re-entered via the admin panel after this migration.
     */
    public function up(): void
    {
        DB::table('events')->update([
            'lotw_password'      => null,
            'lotw_cert_password' => null,
            'qrz_api_key'        => null,
        ]);
    }

    public function down(): void
    {
        // Plain-text values cannot be restored.
    }
};
