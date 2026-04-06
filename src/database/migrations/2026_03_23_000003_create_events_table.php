<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();          // URL-friendly identifier
            $table->string('callsign');                // Special callsign, e.g. HB9VC/25
            $table->string('name')->default('');       // Human-readable name
            $table->text('story');                     // Rich text event description
            $table->string('logo_url')->nullable();    // Path to event logo image

            $table->dateTime('start_date');
            $table->dateTime('end_date');

            // Diploma configuration
            // {"minQsos":10,"modes":{"CW":2,"FT8":5},"bands":{"20m":{"SSB":3}}}
            // JSON columns cannot have DEFAULT values in MySQL — defaults handled in the model
            $table->json('diploma_conditions')->nullable();
            $table->string('diploma_pdf_path')->nullable();    // Template PDF filename in uploads/
            $table->json('diploma_pdf_mapping')->nullable();   // PDF field name → system key
            $table->string('diploma_font')->nullable();        // TTF/OTF filename in uploads/fonts/
            $table->float('diploma_font_size')->nullable();    // Override font size in pts
            $table->float('diploma_font_spacing')->nullable(); // Extra pts between characters
            $table->string('diploma_font_color', 7)->nullable(); // Hex color e.g. #F0E8D9

            // Allowed band/mode combinations: {"20m":["SSB","FT8"]}, empty = accept all
            $table->json('allowed_bands_modes')->nullable();

            // QSL card template
            $table->string('qsl_pdf_path')->nullable();

            // LoTW (Logbook of the World) integration
            $table->string('lotw_callsign')->nullable();
            $table->string('lotw_location')->nullable();
            $table->string('lotw_username')->nullable();
            $table->text('lotw_password')->nullable();
            $table->string('lotw_cert_path')->nullable();
            $table->text('lotw_cert_password')->nullable();
            $table->timestamp('lotw_last_sync_at')->nullable();

            // QRZ.com Logbook integration
            $table->text('qrz_api_key')->nullable();
            $table->timestamp('qrz_last_sync_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
