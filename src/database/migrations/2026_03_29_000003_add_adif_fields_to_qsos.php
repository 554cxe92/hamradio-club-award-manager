<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qsos', function (Blueprint $table) {
            // Worked station
            $table->string('name',       120)->nullable()->after('country');
            $table->string('qth',        120)->nullable()->after('name');
            $table->char  ('cont',         2)->nullable()->after('qth');     // NA EU AS AF OC SA AN
            $table->unsignedTinyInteger('cqz') ->nullable()->after('cont');
            $table->unsignedTinyInteger('ituz')->nullable()->after('cqz');
            $table->string('gridsquare',  10)->nullable()->after('ituz');
            $table->string('lat',         16)->nullable()->after('gridsquare');
            $table->string('lon',         16)->nullable()->after('lat');
            $table->string('state',       10)->nullable()->after('lon');
            $table->char  ('qsl_sent',     1)->nullable()->after('state');
            $table->char  ('qsl_rcvd',     1)->nullable()->after('qsl_sent');
            $table->float ('tx_pwr')        ->nullable()->after('qsl_rcvd');
            $table->text  ('comment')       ->nullable()->after('tx_pwr');
            $table->string('time_off',     6)->nullable()->after('comment');  // HHMMSS raw

            // Operating station (per-operator MY_* fields)
            $table->string('my_gridsquare', 10)->nullable()->after('time_off');
            $table->string('my_name',       80)->nullable()->after('my_gridsquare');
            $table->string('my_city',       80)->nullable()->after('my_name');
            $table->unsignedSmallInteger('my_dxcc')  ->nullable()->after('my_city');
            $table->string('my_country',    60)->nullable()->after('my_dxcc');
            $table->unsignedTinyInteger('my_cqz')    ->nullable()->after('my_country');
            $table->unsignedTinyInteger('my_ituz')   ->nullable()->after('my_cqz');
        });
    }

    public function down(): void
    {
        Schema::table('qsos', function (Blueprint $table) {
            $table->dropColumn([
                'name', 'qth', 'cont', 'cqz', 'ituz', 'gridsquare', 'lat', 'lon',
                'state', 'qsl_sent', 'qsl_rcvd', 'tx_pwr', 'comment', 'time_off',
                'my_gridsquare', 'my_name', 'my_city', 'my_dxcc', 'my_country',
                'my_cqz', 'my_ituz',
            ]);
        });
    }
};
