<?php

namespace Database\Seeders;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DevAdminSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $user = User::create([
                'password' => 'Admin1234!',
                'role'     => 'admin',
            ]);

            Profile::create([
                'user_id'  => $user->id,
                'callsign' => 'HB9ADM',
            ]);
        });

        $this->command->info('Dev admin created — callsign: HB9ADM / password: Admin1234!');
    }
}
