<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

class PresentationSeeder extends Seeder
{
    public const string PASSWORD = '123';

    /** @var list<array{nik: string, name: string, role: string}> */
    public const array STAFF = [
        ['nik' => 'IT001', 'name' => 'Admin IT', 'role' => 'it'],
        ['nik' => 'GA001', 'name' => 'Admin GA', 'role' => 'ga'],
    ];

    /**
     * Referensi nama/plat: Excel GA, sheet Standar Waktu. NIK adalah contoh presentasi.
     * Satu User default untuk kedua fase; anggota lain pada Excel tetap menjadi pilihan master.
     *
     * @var list<array{nik: string, name: string, origin: string, user: string, plate: string, vehicle: string, type: string}>
     */
    public const array DRIVERS = [
        ['nik' => 'DRV001', 'name' => 'Anang', 'origin' => 'AST', 'user' => 'USR001', 'plate' => 'H 1699 PQ', 'vehicle' => 'Toyota Innova', 'type' => 'MPV'],
        ['nik' => 'DRV002', 'name' => 'Widi', 'origin' => 'AST', 'user' => 'USR004', 'plate' => 'H 1132 EY', 'vehicle' => 'Toyota Innova', 'type' => 'MPV'],
        ['nik' => 'DRV003', 'name' => 'Ghofar', 'origin' => 'MESS', 'user' => 'USR005', 'plate' => 'H 1391 CW', 'vehicle' => 'Toyota Alphard', 'type' => 'MPV'],
        ['nik' => 'DRV004', 'name' => 'Azil', 'origin' => 'AST', 'user' => 'USR006', 'plate' => 'H 1706 PQ', 'vehicle' => 'Toyota Innova Reborn', 'type' => 'MPV'],
        ['nik' => 'DRV005', 'name' => 'Darto', 'origin' => 'MESS', 'user' => 'USR008', 'plate' => 'H 1545 VY', 'vehicle' => 'Toyota Innova Reborn', 'type' => 'MPV'],
        ['nik' => 'DRV006', 'name' => 'Dirman', 'origin' => 'AST', 'user' => 'USR007', 'plate' => 'H 1002 UQ', 'vehicle' => 'Toyota Innova Reborn', 'type' => 'MPV'],
        ['nik' => 'DRV007', 'name' => 'Ayub', 'origin' => 'AST', 'user' => 'USR010', 'plate' => 'H 1455 UQ', 'vehicle' => 'Toyota Innova Reborn', 'type' => 'MPV'],
        ['nik' => 'DRV008', 'name' => 'Andhorin / Nur', 'origin' => 'AST', 'user' => 'USR011', 'plate' => 'H 1185 HY', 'vehicle' => 'Suzuki Ertiga Hybrid', 'type' => 'Hybrid'],
        ['nik' => 'DRV009', 'name' => 'Anton', 'origin' => 'AST', 'user' => 'USR013', 'plate' => 'H 1187 HY', 'vehicle' => 'Suzuki Ertiga Hybrid', 'type' => 'Hybrid'],
        ['nik' => 'DRV010', 'name' => 'Indra', 'origin' => 'MESS', 'user' => 'USR015', 'plate' => 'H 1275 CY', 'vehicle' => 'Toyota Innova Hybrid', 'type' => 'Hybrid'],
        ['nik' => 'DRV011', 'name' => 'Sidik', 'origin' => 'MESS', 'user' => 'USR018', 'plate' => 'H 1003 VY', 'vehicle' => 'Toyota Innova Hybrid', 'type' => 'Hybrid'],
        ['nik' => 'DRV012', 'name' => 'Bhe', 'origin' => 'MESS', 'user' => 'USR019', 'plate' => 'H 1213 DY', 'vehicle' => 'Toyota Innova Hybrid', 'type' => 'Hybrid'],
        ['nik' => 'DRV013', 'name' => 'Putra', 'origin' => 'AST', 'user' => 'USR020', 'plate' => 'H 1026 WX', 'vehicle' => 'Toyota Innova Hybrid', 'type' => 'Hybrid'],
        ['nik' => 'DRV014', 'name' => 'Mony', 'origin' => 'AST', 'user' => 'USR021', 'plate' => 'H 1027 WX', 'vehicle' => 'Toyota Innova Hybrid', 'type' => 'Hybrid'],
        ['nik' => 'DRV015', 'name' => 'Samuri', 'origin' => 'AST', 'user' => 'USR022', 'plate' => 'H 1231 WX', 'vehicle' => 'BYD EV', 'type' => 'EV'],
    ];

    /**
     * Waktu jemput adalah standar operasional, bukan bukti absensi.
     * Tempuh AST berasal dari selisih G/H Excel; return AST disamakan sebagai asumsi demo V5.
     * MESS memakai konfirmasi langsung, tanpa tambahan persiapan 15 menit/selisih K/L lama.
     *
     * @var list<array{nik: string, name: string, driver: string, pickup: string, travel: int}>
     */
    public const array PASSENGERS = [
        ['nik' => 'USR001', 'name' => 'Andreas', 'driver' => 'DRV001', 'pickup' => '06:00', 'travel' => 30],
        ['nik' => 'USR002', 'name' => 'Yuli', 'driver' => 'DRV001', 'pickup' => '06:00', 'travel' => 30],
        ['nik' => 'USR003', 'name' => 'Asti', 'driver' => 'DRV001', 'pickup' => '06:00', 'travel' => 30],
        ['nik' => 'USR004', 'name' => 'Aijaz', 'driver' => 'DRV002', 'pickup' => '06:15', 'travel' => 30],
        ['nik' => 'USR005', 'name' => 'Mr Harada', 'driver' => 'DRV003', 'pickup' => '06:00', 'travel' => 0],
        ['nik' => 'USR006', 'name' => 'Agus', 'driver' => 'DRV004', 'pickup' => '06:00', 'travel' => 30],
        ['nik' => 'USR007', 'name' => 'Haris', 'driver' => 'DRV006', 'pickup' => '06:00', 'travel' => 30],
        ['nik' => 'USR008', 'name' => 'Mr Khoo', 'driver' => 'DRV005', 'pickup' => '06:00', 'travel' => 0],
        ['nik' => 'USR009', 'name' => 'Mr Tan', 'driver' => 'DRV005', 'pickup' => '06:00', 'travel' => 0],
        ['nik' => 'USR010', 'name' => 'Ari', 'driver' => 'DRV007', 'pickup' => '06:30', 'travel' => 30],
        ['nik' => 'USR011', 'name' => 'Larno', 'driver' => 'DRV008', 'pickup' => '06:15', 'travel' => 45],
        ['nik' => 'USR012', 'name' => 'Puthut', 'driver' => 'DRV008', 'pickup' => '06:15', 'travel' => 45],
        ['nik' => 'USR013', 'name' => 'Yungyun', 'driver' => 'DRV009', 'pickup' => '06:00', 'travel' => 30],
        ['nik' => 'USR014', 'name' => 'Bagus', 'driver' => 'DRV009', 'pickup' => '06:00', 'travel' => 30],
        ['nik' => 'USR015', 'name' => 'Mr Ito', 'driver' => 'DRV010', 'pickup' => '06:00', 'travel' => 0],
        ['nik' => 'USR016', 'name' => 'Mr Fujii', 'driver' => 'DRV010', 'pickup' => '06:00', 'travel' => 0],
        ['nik' => 'USR017', 'name' => 'Mr Takaishi', 'driver' => 'DRV010', 'pickup' => '06:00', 'travel' => 0],
        ['nik' => 'USR018', 'name' => 'Mr Hibino & Family', 'driver' => 'DRV011', 'pickup' => '06:00', 'travel' => 0],
        ['nik' => 'USR019', 'name' => 'Mr Omura & Family', 'driver' => 'DRV012', 'pickup' => '06:00', 'travel' => 0],
        ['nik' => 'USR020', 'name' => 'Mr Ide', 'driver' => 'DRV013', 'pickup' => '06:00', 'travel' => 30],
        ['nik' => 'USR021', 'name' => 'Mrs Yuko', 'driver' => 'DRV014', 'pickup' => '05:30', 'travel' => 0],
        ['nik' => 'USR022', 'name' => 'Endang', 'driver' => 'DRV015', 'pickup' => '05:30', 'travel' => 0],
    ];

    public static function ensureAllowed(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Presentation data is restricted to local or testing environments.');
        }
    }

    public function run(): void
    {
        self::ensureAllowed();
        DB::transaction(function (): void {
            $this->call([PresentationAccountSeeder::class, PresentationOperationalSeeder::class]);
        });
    }
}
