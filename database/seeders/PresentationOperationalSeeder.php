<?php

namespace Database\Seeders;

use App\Models\Driver;
use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PresentationOperationalSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        PresentationSeeder::ensureAllowed();
        DB::transaction(function (): void {
            $accounts = User::query()->get()->keyBy('nik');
            foreach (PresentationSeeder::DRIVERS as $row) {
                $vehicle = Vehicle::query()->firstOrCreate(['plate_number' => $row['plate']], ['name' => $row['vehicle'], 'vehicle_type' => $row['type'], 'is_active' => true]);
                Driver::query()->firstOrCreate(['user_id' => $accounts[$row['nik']]->id], [
                    'default_vehicle_id' => $vehicle->id, 'default_origin_type' => $row['origin'], 'default_return_destination_type' => $row['origin'],
                ]);
            }
            Vehicle::query()->firstOrCreate(['plate_number' => 'H 1827 LW'], ['name' => 'Toyota Innova Cadangan', 'vehicle_type' => 'MPV', 'is_active' => true]);
            $drivers = Driver::query()->with('user')->get()->keyBy('user.nik');
            foreach (PresentationSeeder::PASSENGERS as $row) {
                $driver = $drivers[$row['driver']];
                $passenger = Passenger::query()->firstOrCreate(['user_id' => $accounts[$row['nik']]->id], [
                    'default_driver_id' => $driver->id, 'default_origin_type' => $driver->default_origin_type,
                ]);
                ServiceStandard::query()->firstOrCreate(['passenger_id' => $passenger->id, 'origin_type' => $driver->default_origin_type, 'version' => 1], [
                    'pickup_time' => $row['pickup'].':00', 'timezone' => 'Asia/Jakarta', 'outbound_minutes' => $row['travel'], 'return_minutes' => $row['travel'],
                    'is_active' => true, 'created_by_user_id' => $accounts['IT001']->id,
                ]);
            }
            $passengers = Passenger::query()->with('user')->get()->keyBy('user.nik');
            foreach (PresentationSeeder::DRIVERS as $row) {
                $driver = $drivers[$row['nik']];
                if ($driver->default_passenger_id === null) {
                    $driver->update(['default_passenger_id' => $passengers[$row['user']]->id]);
                }
            }
            foreach (['attendance.view', 'attendance.edit', 'attendance.review'] as $ability) {
                if (! DB::table('role_permissions')->where('role', 'ga')->where('ability', $ability)->exists()) {
                    DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => $ability]);
                }
            }
        });
    }
}
