<?php

namespace App\Http\Resources\Api\V1;

use App\AuditRecorder;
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
        'report_export' => 'Laporan Excel',
        'report_delivery' => 'Pengiriman email',
        'smtp_settings' => 'Server SMTP',
    ];

    private const array FIELDS = [
        'portal' => 'Portal',
        'attempted_nik' => 'NIK dicoba',
        'failure_reason' => 'Alasan gagal',
        'nik' => 'NIK',
        'name' => 'Nama',
        'role' => 'Role',
        'is_active' => 'Akun aktif',
        'password_changed' => 'Kata sandi diganti',
        'permissions' => 'Hak akses',
        'code' => 'Kode lokasi',
        'type' => 'Jenis lokasi',
        'latitude' => 'Lintang',
        'longitude' => 'Bujur',
        'radius_meters' => 'Radius (m)',
        'plate_number' => 'Plat nomor',
        'brand' => 'Brand',
        'model' => 'Model',
        'user_id' => 'ID akun',
        'default_driver_id' => 'ID Driver default',
        'default_vehicle_id' => 'ID kendaraan default',
        'default_vehicle_origin' => 'Asal kendaraan',
        'driver_name' => 'Nama Driver',
        'driver_nik' => 'NIK Driver',
        'service_date' => 'Tanggal kerja',
        'location_name' => 'Lokasi',
        'location_type' => 'Jenis lokasi absen',
        'nearest_location_name' => 'Lokasi terdekat',
        'distance_meters' => 'Jarak dari titik (m)',
        'accuracy_meters' => 'Akurasi GPS (m)',
        'rejection_reason' => 'Alasan penolakan',
        'destination_type' => 'Jalur pulang',
        'recipient_name' => 'Pihak Clock Out',
        'vehicle_model' => 'Model kendaraan',
        'selected_at' => 'Waktu pemilihan',
        'duration_minutes' => 'Durasi kerja (menit)',
        'recognized.start_at' => 'Clock In',
        'recognized.end_at' => 'Clock Out',
        'recognized.duration_minutes' => 'Durasi kerja (menit)',
        'revision_number' => 'Nomor koreksi',
        'reason' => 'Alasan koreksi',
        'reviewed' => 'Sudah ditinjau',
        'notes' => 'Catatan',
        'report_type' => 'Jenis laporan',
        'frequency' => 'Jenis laporan',
        'filename' => 'Nama file',
        'send_time' => 'Jam kirim (WIB)',
        'day_of_month' => 'Tanggal kirim rutin',
        'is_enabled' => 'Jadwal aktif',
        'recipients' => 'Email penerima',
        'email' => 'Email tujuan',
        'status' => 'Status',
        'sent_count' => 'Terkirim',
        'failed_count' => 'Gagal',
        'error_message' => 'Pesan gagal',
        'period_mode' => 'Periode laporan',
        'period_start' => 'Awal periode',
        'period_end' => 'Akhir periode',
        'send_on_date' => 'Tanggal kirim',
        'host' => 'Host SMTP',
        'port' => 'Port',
        'encryption' => 'Enkripsi',
        'from_address' => 'Email pengirim',
        'from_name' => 'Nama pengirim',
        'has_password' => 'Kata sandi tersimpan',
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
        [$group, $category, $label] = AuditLog::actionMeta($this->action);
        $target = self::SUBJECTS[$this->subject_type ?? ''] ?? ($this->subject_id === null ? '—' : 'Data');

        $attemptedNik = $this->action === 'auth.login_failed'
            ? $this->stringValue($this->after_values, 'attempted_nik')
            : null;

        $actorName = $this->actor?->name
            ?? ($attemptedNik !== null ? 'Tamu ('.$attemptedNik.')' : 'Sistem');

        return [
            'id' => (string) $this->id,
            'occurred_at' => $this->occurred_at->toISOString(),
            'actor_name' => $actorName,
            'actor_nik' => $this->actor?->nik ?? $attemptedNik,
            'actor_role' => $this->actor_role,
            'action_key' => $this->action,
            'action' => $label,
            'group_key' => $group,
            'group' => AuditLog::GROUPS[$group ?? ''] ?? 'Lainnya',
            'category' => AuditLog::CATEGORIES[$category ?? ''] ?? 'Lainnya',
            'target' => $this->subject_id === null ? $target : $target.' #'.$this->subject_id,
            'summary' => $this->summary(),
            'ip_address' => $this->ip_address,
            'device' => AuditRecorder::summarizeUserAgent($this->user_agent),
            'changes' => $this->when($this->includeChanges, fn (): array => $this->changes()),
        ];
    }

    private function summary(): ?string
    {
        $after = is_array($this->after_values) ? $this->after_values : [];
        $before = is_array($this->before_values) ? $this->before_values : [];
        $source = $after !== [] ? $after : $before;

        return match ($this->action) {
            'auth.login', 'auth.logout' => $this->stringValue($after, 'portal'),
            'auth.login_failed' => $this->joinParts([
                $this->prefixed($this->stringValue($after, 'attempted_nik'), 'NIK '),
                $this->stringValue($after, 'failure_reason'),
            ]),
            'attendance.clock_in', 'attendance.clock_out_security', 'attendance.clock_out_user' => $this->joinParts([
                $this->stringValue($after, 'driver_name'),
                $this->stringValue($after, 'location_name'),
                $this->stringValue($after, 'plate_number'),
            ]),
            'attendance.clock_in_rejected', 'attendance.clock_out_rejected' => $this->joinParts([
                $this->stringValue($after, 'rejection_reason'),
                $this->prefixed($this->stringValue($after, 'nearest_location_name'), 'Terdekat: '),
            ]),
            'attendance.return_selected' => $this->joinParts([
                $this->stringValue($after, 'destination_type'),
                $this->stringValue($after, 'recipient_name'),
                $this->stringValue($after, 'plate_number'),
            ]),
            'attendance.return_reassigned' => $this->joinParts([
                $this->stringValue($before, 'recipient_name') !== null && $this->stringValue($after, 'recipient_name') !== null
                    ? $this->stringValue($before, 'recipient_name').' → '.$this->stringValue($after, 'recipient_name')
                    : $this->stringValue($after, 'recipient_name'),
                $this->stringValue($after, 'plate_number'),
            ]),
            'attendance.corrected' => $this->stringValue($after, 'reason'),
            'master.accounts.created', 'master.accounts.updated', 'master.accounts.deleted' => $this->joinParts([
                $this->stringValue($source, 'name'),
                $this->stringValue($source, 'nik'),
            ]),
            'master.vehicles.created', 'master.vehicles.updated', 'master.vehicles.deleted' => $this->joinParts([
                $this->stringValue($source, 'plate_number'),
                $this->stringValue($source, 'model'),
            ]),
            'master.locations.created', 'master.locations.updated', 'master.locations.deleted' => $this->joinParts([
                $this->stringValue($source, 'name'),
                $this->stringValue($source, 'type'),
            ]),
            'report.exported' => $this->joinParts([
                $this->stringValue($after, 'report_type'),
                $this->stringValue($after, 'driver_name'),
                $this->dateRangeSummary($after),
                $this->stringValue($after, 'filename'),
            ]),
            'smtp_settings.updated' => $this->joinParts([
                $this->stringValue($after, 'host'),
                isset($after['port']) && is_scalar($after['port']) ? 'Port '.$after['port'] : null,
            ]),
            'smtp_settings.tested' => $this->joinParts([
                $this->stringValue($after, 'host'),
                $this->stringValue($after, 'status'),
            ]),
            'report_schedule.updated' => $this->joinParts([
                match ($this->stringValue($after, 'frequency')) {
                    'daily' => 'Harian',
                    'monthly' => 'Bulanan',
                    default => $this->stringValue($after, 'frequency'),
                },
                $this->stringValue($after, 'send_time') !== null ? $this->stringValue($after, 'send_time').' WIB' : null,
            ]),
            'report_schedule.tested' => $this->joinParts([
                $this->stringValue($after, 'frequency'),
                $this->stringValue($after, 'email'),
                $this->stringValue($after, 'status'),
            ]),
            'report_schedule.dispatched' => $this->joinParts([
                $this->stringValue($after, 'frequency'),
                $this->dateRangeSummary($after),
                is_array($after['recipients'] ?? null) ? count($after['recipients']).' penerima' : null,
            ]),
            default => null,
        };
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

    /** @param array<string, mixed> $values */
    private function stringValue(array $values, string $key): ?string
    {
        $value = $values[$key] ?? null;
        if (! is_scalar($value)) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function prefixed(?string $value, string $prefix): ?string
    {
        return $value === null ? null : $prefix.$value;
    }

    /** @param array<string, mixed> $values */
    private function dateRangeSummary(array $values): ?string
    {
        $start = $this->stringValue($values, 'period_start');
        $end = $this->stringValue($values, 'period_end');
        if ($start === null || $end === null) {
            return $start ?? $end;
        }

        return $start === $end ? $start : $start.' s/d '.$end;
    }

    /** @param list<?string> $parts */
    private function joinParts(array $parts): ?string
    {
        $filtered = array_values(array_filter($parts, static fn (?string $part): bool => $part !== null && $part !== ''));

        return $filtered === [] ? null : implode(' · ', $filtered);
    }
}
