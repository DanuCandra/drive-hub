<?php

namespace App\Http\Resources\Api\V1;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/** @mixin AuditLog */
class AdminAuditLogResource extends JsonResource
{
    private const array SUBJECTS = [
        User::class => 'Akun',
        Driver::class => 'Driver',
        Passenger::class => 'User',
        Location::class => 'Lokasi',
        Vehicle::class => 'Kendaraan',
        WorkSession::class => 'Sesi kerja',
        'attendance_revision' => 'Koreksi absensi',
        'attendance_review' => 'Tinjauan absensi',
        'role' => 'Hak akses GA',
        'report_schedule' => 'Jadwal email',
        'smtp_settings' => 'Server SMTP',
    ];

    private const array FIELDS = [
        'nik' => 'NIK', 'name' => 'Nama', 'role' => 'Role', 'is_active' => 'Akun aktif',
        'password_changed' => 'Kata sandi diganti', 'permissions' => 'Hak akses',
        'code' => 'Kode lokasi', 'type' => 'Jenis lokasi', 'latitude' => 'Lintang',
        'longitude' => 'Bujur', 'radius_meters' => 'Radius (m)',
        'plate_number' => 'Plat nomor', 'brand' => 'Brand', 'model' => 'Model',
        'user_id' => 'ID akun', 'default_driver_id' => 'ID Driver default',
        'default_vehicle_id' => 'ID kendaraan default', 'default_vehicle_origin' => 'Asal kendaraan',
        'destination_type' => 'Jalur pulang', 'recipient_name' => 'Pihak Clock Out',
        'vehicle_model' => 'Model kendaraan', 'selected_at' => 'Waktu pemilihan',
        'recognized.start_at' => 'Clock In', 'recognized.end_at' => 'Clock Out',
        'recognized.duration_minutes' => 'Durasi kerja (menit)', 'revision_number' => 'Nomor koreksi',
        'reason' => 'Alasan koreksi', 'reviewed' => 'Sudah ditinjau', 'notes' => 'Catatan',
        'frequency' => 'Jenis laporan', 'send_time' => 'Jam kirim (WIB)',
        'day_of_month' => 'Tanggal kirim rutin', 'is_enabled' => 'Jadwal aktif',
        'recipients' => 'Email penerima', 'period_mode' => 'Periode laporan',
        'period_start' => 'Awal periode', 'period_end' => 'Akhir periode', 'send_on_date' => 'Tanggal kirim',
        'host' => 'Host SMTP', 'port' => 'Port', 'encryption' => 'Enkripsi',
        'from_address' => 'Email pengirim', 'from_name' => 'Nama pengirim', 'has_password' => 'Kata sandi tersimpan',
    ];

    private bool $includeChanges = false;

    public function withChanges(): self
    {
        $this->includeChanges = true;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        [$category, $label] = AuditLog::ACTIONS[$this->action] ?? [null, 'Aktivitas lain'];
        $target = self::SUBJECTS[$this->subject_type ?? ''] ?? ($this->subject_id === null ? '—' : 'Data');

        return [
            'id' => (string) $this->id,
            'occurred_at' => $this->occurred_at->toISOString(),
            'actor_name' => $this->actor?->name ?? 'Sistem',
            'actor_nik' => $this->actor?->nik,
            'actor_role' => $this->actor_role,
            'action' => $label,
            'category' => AuditLog::CATEGORIES[$category ?? ''] ?? 'Lainnya',
            'target' => $this->subject_id === null ? $target : $target.' #'.$this->subject_id,
            'changes' => $this->when($this->includeChanges, fn (): array => $this->changes()),
        ];
    }

    /** @return list<array{field: string, label: string, before: mixed, after: mixed}> */
    private function changes(): array
    {
        $changes = [];
        foreach (self::FIELDS as $field => $label) {
            $before = $this->safeValue(Arr::get($this->before_values ?? [], $field), $field);
            $after = $this->safeValue(Arr::get($this->after_values ?? [], $field), $field);
            if ($before !== $after) {
                $changes[] = ['field' => $field, 'label' => $label, 'before' => $before, 'after' => $after];
            }
        }

        return $changes;
    }

    /** @return scalar|list<string>|null */
    private function safeValue(mixed $value, string $field): mixed
    {
        if (is_array($value) && in_array($field, ['permissions', 'recipients'], true)) {
            return array_values(array_filter($value, is_string(...)));
        }

        return is_scalar($value) ? $value : null;
    }
}
