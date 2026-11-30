<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

class AccountSeeder extends Seeder
{
    public function run(): void
    {
        DevelopmentSeeder::ensureAllowed();

        DB::transaction(function (): void {
            $accounts = DevelopmentSeeder::STAFF;

            foreach (DevelopmentSeeder::DRIVERS as $driver) {
                $accounts[] = ['nik' => $driver['nik'], 'name' => $driver['name'], 'role' => 'driver'];
            }

            foreach (DevelopmentSeeder::PASSENGERS as $passenger) {
                $accounts[] = ['nik' => $passenger['nik'], 'name' => $passenger['name'], 'role' => 'user'];
            }

            foreach ($accounts as $attributes) {
                $account = User::query()->where('nik', $attributes['nik'])->first();

                if ($account !== null) {
                    if ($account->role !== $attributes['role']) {
                        throw new LogicException('NIK '.$attributes['nik'].' belongs to another role. No account was changed.');
                    }

                    continue;
                }

                $account = new User([
                    'nik' => $attributes['nik'],
                    'name' => $attributes['name'],
                    'password' => DevelopmentSeeder::PASSWORD,
                ]);
                $account->forceFill([
                    'role' => $attributes['role'],
                    'is_active' => true,
                    'must_change_password' => false,
                ])->save();
            }
        });
    }
}
