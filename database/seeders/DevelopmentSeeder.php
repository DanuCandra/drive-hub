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
    ];

    /** @var list<array{nik: string, name: string, plate: string, brand: string, model: string}> */
    public const array DRIVERS = [
        ['nik' => 'DRV001', 'name' => 'Anang', 'plate' => 'H 1699 PQ', 'brand' => 'Toyota', 'model' => 'Innova'],
        ['nik' => 'DRV002', 'name' => 'Widi', 'plate' => 'H 1132 EY', 'brand' => 'Toyota', 'model' => 'Innova'],
        ['nik' => 'DRV003', 'name' => 'Ghofar', 'plate' => 'H 1391 CW', 'brand' => 'Toyota', 'model' => 'Alphard'],
        ['nik' => 'DRV004', 'name' => 'Azil', 'plate' => 'H 1706 PQ', 'brand' => 'Toyota', 'model' => 'Innova Reborn'],
        ['nik' => 'DRV005', 'name' => 'Darto', 'plate' => 'H 1545 VY', 'brand' => 'Toyota', 'model' => 'Innova Reborn'],
        ['nik' => 'DRV006', 'name' => 'Dirman', 'plate' => 'H 1002 UQ', 'brand' => 'Toyota', 'model' => 'Innova Reborn'],
        ['nik' => 'DRV007', 'name' => 'Ayub', 'plate' => 'H 1455 UQ', 'brand' => 'Toyota', 'model' => 'Innova Reborn'],
        ['nik' => 'DRV008', 'name' => 'Andhorin / Nur', 'plate' => 'H 1185 HY', 'brand' => 'Suzuki', 'model' => 'Ertiga Hybrid'],
        ['nik' => 'DRV009', 'name' => 'Anton', 'plate' => 'H 1187 HY', 'brand' => 'Suzuki', 'model' => 'Ertiga Hybrid'],
        ['nik' => 'DRV010', 'name' => 'Indra', 'plate' => 'H 1275 CY', 'brand' => 'Toyota', 'model' => 'Innova Hybrid'],
        ['nik' => 'DRV011', 'name' => 'Sidik', 'plate' => 'H 1003 VY', 'brand' => 'Toyota', 'model' => 'Innova Hybrid'],
        ['nik' => 'DRV012', 'name' => 'Bhe', 'plate' => 'H 1213 DY', 'brand' => 'Toyota', 'model' => 'Innova Hybrid'],
        ['nik' => 'DRV013', 'name' => 'Putra', 'plate' => 'H 1026 WX', 'brand' => 'Toyota', 'model' => 'Innova Hybrid'],
        ['nik' => 'DRV014', 'name' => 'Mony', 'plate' => 'H 1027 WX', 'brand' => 'Toyota', 'model' => 'Innova Hybrid'],
        ['nik' => 'DRV015', 'name' => 'Samuri', 'plate' => 'H 1231 WX', 'brand' => 'BYD', 'model' => 'EV'],
    ];

    /**
     * Names and plates follow the earlier GA reference. Durations are editable test fixtures.
     *
     * @var list<array{nik: string, name: string, driver: string, origin: string, mess: ?string, pickup: string, return_minutes: int}>
     */
    public const array PASSENGERS = [
        ['nik' => 'USR001', 'name' => 'Andreas', 'driver' => 'DRV001', 'origin' => 'AST', 'mess' => null, 'pickup' => '06:00', 'return_minutes' => 30],
        ['nik' => 'USR002', 'name' => 'Yuli', 'driver' => 'DRV001', 'origin' => 'AST', 'mess' => null, 'pickup' => '06:00', 'return_minutes' => 30],
        ['nik' => 'USR003', 'name' => 'Asti', 'driver' => 'DRV001', 'origin' => 'AST', 'mess' => null, 'pickup' => '06:00', 'return_minutes' => 30],
        ['nik' => 'USR004', 'name' => 'Aijaz', 'driver' => 'DRV002', 'origin' => 'AST', 'mess' => null, 'pickup' => '06:15', 'return_minutes' => 30],
        ['nik' => 'USR005', 'name' => 'Mr Harada', 'driver' => 'DRV003', 'origin' => 'MESS', 'mess' => 'MESS-HARADA', 'pickup' => '06:00', 'return_minutes' => 0],
        ['nik' => 'USR006', 'name' => 'Agus', 'driver' => 'DRV004', 'origin' => 'AST', 'mess' => null, 'pickup' => '06:00', 'return_minutes' => 30],
        ['nik' => 'USR007', 'name' => 'Haris', 'driver' => 'DRV006', 'origin' => 'AST', 'mess' => null, 'pickup' => '06:00', 'return_minutes' => 30],
        ['nik' => 'USR008', 'name' => 'Mr Khoo', 'driver' => 'DRV005', 'origin' => 'MESS', 'mess' => 'MESS-KHOO', 'pickup' => '06:00', 'return_minutes' => 0],
        ['nik' => 'USR009', 'name' => 'Mr Tan', 'driver' => 'DRV005', 'origin' => 'MESS', 'mess' => 'MESS-KHOO', 'pickup' => '06:00', 'return_minutes' => 0],
        ['nik' => 'USR010', 'name' => 'Ari', 'driver' => 'DRV007', 'origin' => 'AST', 'mess' => null, 'pickup' => '06:30', 'return_minutes' => 30],
        ['nik' => 'USR011', 'name' => 'Larno', 'driver' => 'DRV008', 'origin' => 'AST', 'mess' => null, 'pickup' => '06:15', 'return_minutes' => 45],
        ['nik' => 'USR012', 'name' => 'Puthut', 'driver' => 'DRV008', 'origin' => 'AST', 'mess' => null, 'pickup' => '06:15', 'return_minutes' => 45],
        ['nik' => 'USR013', 'name' => 'Yungyun', 'driver' => 'DRV009', 'origin' => 'AST', 'mess' => null, 'pickup' => '06:00', 'return_minutes' => 30],
        ['nik' => 'USR014', 'name' => 'Bagus', 'driver' => 'DRV009', 'origin' => 'AST', 'mess' => null, 'pickup' => '06:00', 'return_minutes' => 30],
        ['nik' => 'USR015', 'name' => 'Mr Ito', 'driver' => 'DRV010', 'origin' => 'MESS', 'mess' => 'MESS-ITO', 'pickup' => '06:00', 'return_minutes' => 0],
        ['nik' => 'USR016', 'name' => 'Mr Fujii', 'driver' => 'DRV010', 'origin' => 'MESS', 'mess' => 'MESS-ITO', 'pickup' => '06:00', 'return_minutes' => 0],
        ['nik' => 'USR017', 'name' => 'Mr Takaishi', 'driver' => 'DRV010', 'origin' => 'MESS', 'mess' => 'MESS-ITO', 'pickup' => '06:00', 'return_minutes' => 0],
        ['nik' => 'USR018', 'name' => 'Mr Hibino & Family', 'driver' => 'DRV011', 'origin' => 'MESS', 'mess' => 'MESS-HIBINO', 'pickup' => '06:00', 'return_minutes' => 0],
        ['nik' => 'USR019', 'name' => 'Mr Omura & Family', 'driver' => 'DRV012', 'origin' => 'MESS', 'mess' => 'MESS-OMURA', 'pickup' => '06:00', 'return_minutes' => 0],
        ['nik' => 'USR020', 'name' => 'Mr Ide', 'driver' => 'DRV013', 'origin' => 'AST', 'mess' => null, 'pickup' => '06:00', 'return_minutes' => 30],
        ['nik' => 'USR021', 'name' => 'Mrs Yuko', 'driver' => 'DRV014', 'origin' => 'AST', 'mess' => null, 'pickup' => '05:30', 'return_minutes' => 0],
        ['nik' => 'USR022', 'name' => 'Endang', 'driver' => 'DRV015', 'origin' => 'AST', 'mess' => null, 'pickup' => '05:30', 'return_minutes' => 0],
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
                ServiceStandardSeeder::class,
                RolePermissionSeeder::class,
                ReportSettingSeeder::class,
            ]);
        });
    }
}
