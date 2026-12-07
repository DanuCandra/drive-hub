<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

class DevelopmentSeeder extends Seeder
{
    public const string PASSWORD = '123';

    /** @var list<array{nik: string, name: string, role: string}> */
    public const array STAFF = [
        ['nik' => 'IT001', 'name' => 'Admin IT', 'role' => 'it'],
        ['nik' => 'GA001', 'name' => 'Admin GA', 'role' => 'ga'],
        ['nik' => 'SEC001', 'name' => 'Security AST', 'role' => 'security'],
    ];

    /** @var list<array{nik: string, name: string, plate: string, brand: string, model: string, origin: string}> */
    public const array DRIVERS = [
        ['nik' => 'DRV001', 'name' => 'Anang', 'plate' => 'H 1699 PQ', 'brand' => 'Toyota', 'model' => 'Innova', 'origin' => 'AST'],
        ['nik' => 'DRV002', 'name' => 'Widi', 'plate' => 'H 1132 EY', 'brand' => 'Toyota', 'model' => 'Innova', 'origin' => 'AST'],
        ['nik' => 'DRV003', 'name' => 'Ghofar', 'plate' => 'H 1391 CW', 'brand' => 'Toyota', 'model' => 'Alphard', 'origin' => 'MESS'],
        ['nik' => 'DRV004', 'name' => 'Azil', 'plate' => 'H 1706 PQ', 'brand' => 'Toyota', 'model' => 'Innova Reborn', 'origin' => 'AST'],
        ['nik' => 'DRV005', 'name' => 'Darto', 'plate' => 'H 1545 VY', 'brand' => 'Toyota', 'model' => 'Innova Reborn', 'origin' => 'MESS'],
        ['nik' => 'DRV006', 'name' => 'Dirman', 'plate' => 'H 1002 UQ', 'brand' => 'Toyota', 'model' => 'Innova Reborn', 'origin' => 'AST'],
        ['nik' => 'DRV007', 'name' => 'Ayub', 'plate' => 'H 1455 UQ', 'brand' => 'Toyota', 'model' => 'Innova Reborn', 'origin' => 'AST'],
        ['nik' => 'DRV008', 'name' => 'Andhorin / Nur', 'plate' => 'H 1185 HY', 'brand' => 'Suzuki', 'model' => 'Ertiga Hybrid', 'origin' => 'AST'],
        ['nik' => 'DRV009', 'name' => 'Anton', 'plate' => 'H 1187 HY', 'brand' => 'Suzuki', 'model' => 'Ertiga Hybrid', 'origin' => 'AST'],
        ['nik' => 'DRV010', 'name' => 'Indra', 'plate' => 'H 1275 CY', 'brand' => 'Toyota', 'model' => 'Innova Hybrid', 'origin' => 'MESS'],
        ['nik' => 'DRV011', 'name' => 'Sidik', 'plate' => 'H 1003 VY', 'brand' => 'Toyota', 'model' => 'Innova Hybrid', 'origin' => 'MESS'],
        ['nik' => 'DRV012', 'name' => 'Bhe', 'plate' => 'H 1213 DY', 'brand' => 'Toyota', 'model' => 'Innova Hybrid', 'origin' => 'MESS'],
        ['nik' => 'DRV013', 'name' => 'Putra', 'plate' => 'H 1026 WX', 'brand' => 'Toyota', 'model' => 'Innova Hybrid', 'origin' => 'AST'],
        ['nik' => 'DRV014', 'name' => 'Mony', 'plate' => 'H 1027 WX', 'brand' => 'Toyota', 'model' => 'Innova Hybrid', 'origin' => 'AST'],
        ['nik' => 'DRV015', 'name' => 'Samuri', 'plate' => 'H 1231 WX', 'brand' => 'BYD', 'model' => 'EV', 'origin' => 'AST'],
    ];

    /** @var list<array{nik: string, name: string, driver: string, mess: string}> */
    public const array PASSENGERS = [
        ['nik' => 'USR005', 'name' => 'Mr Harada', 'driver' => 'DRV003'],
        ['nik' => 'USR008', 'name' => 'Mr Khoo', 'driver' => 'DRV005'],
        ['nik' => 'USR009', 'name' => 'Mr Tan', 'driver' => 'DRV005'],
        ['nik' => 'USR015', 'name' => 'Mr Ito', 'driver' => 'DRV010'],
        ['nik' => 'USR016', 'name' => 'Mr Fujii', 'driver' => 'DRV010'],
        ['nik' => 'USR017', 'name' => 'Mr Takaishi', 'driver' => 'DRV010'],
        ['nik' => 'USR018', 'name' => 'Mr Hibino & Family', 'driver' => 'DRV011'],
        ['nik' => 'USR019', 'name' => 'Mr Omura & Family', 'driver' => 'DRV012'],
    ];

    public static function ensureAllowed(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Development seed data is restricted to local or testing environments.');
        }
    }

    /** @param array<string, mixed> $identity */
    public static function id(string $table, array $identity): int
    {
        $id = DB::table($table)->where($identity)->value('id');

        if ($id === null) {
            throw new LogicException('Missing seed dependency: '.$table.'. Run DevelopmentSeeder first.');
        }

        return (int) $id;
    }

    /**
     * Insert missing fixtures without overwriting data edited during testing.
     *
     * @param  array<string, mixed>  $identity
     * @param  array<string, mixed>  $values
     */
    public static function record(string $table, array $identity, array $values, bool $timestamps = true): int
    {
        $existing = DB::table($table)->where($identity)->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        $record = array_merge($identity, $values);

        if ($timestamps) {
            $time = now('UTC')->format('Y-m-d H:i:s.u');
            $record += ['created_at' => $time, 'updated_at' => $time];
        }

        return (int) DB::table($table)->insertGetId($record);
    }

    public function run(): void
    {
        self::ensureAllowed();

        DB::transaction(function (): void {
            $this->call([
                AccountSeeder::class,
                LocationSeeder::class,
                VehicleSeeder::class,
                DriverSeeder::class,
                PassengerSeeder::class,
                RolePermissionSeeder::class,
                ReportSettingSeeder::class,
            ]);
        });
    }
}
