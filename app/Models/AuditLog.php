<?php

namespace App\Models;

use Database\Factories\AuditLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['actor_user_id', 'actor_role', 'action', 'subject_type', 'subject_id', 'before_values', 'after_values', 'ip_address', 'user_agent', 'occurred_at'])]
class AuditLog extends RecordedModel
{
    public const array CATEGORIES = [
        'accounts' => 'Akun',
        'permissions' => 'Hak akses',
        'master' => 'Master data',
        'clock-out' => 'Pergantian pihak Clock Out',
        'attendance' => 'Koreksi dan tinjauan absensi',
        'reports' => 'Pengaturan laporan',
    ];

    public const array ACTIONS = [
        'auth.initial_admin_created' => ['accounts', 'Membuat akun IT pertama'],
        'auth.login' => ['accounts', 'Masuk ke aplikasi'],
        'auth.password_changed' => ['accounts', 'Mengganti kata sandi'],
        'master.accounts.created' => ['accounts', 'Menambah akun'],
        'master.accounts.updated' => ['accounts', 'Mengubah akun'],
        'master.accounts.deleted' => ['accounts', 'Menghapus akun'],
        'role_permissions.updated' => ['permissions', 'Mengubah hak akses GA'],
        'master.drivers.created' => ['master', 'Menambah Driver'],
        'master.drivers.updated' => ['master', 'Mengubah Driver'],
        'master.drivers.deleted' => ['master', 'Menghapus Driver'],
        'master.passengers.created' => ['master', 'Menambah User'],
        'master.passengers.updated' => ['master', 'Mengubah User'],
        'master.passengers.deleted' => ['master', 'Menghapus User'],
        'master.vehicles.created' => ['master', 'Menambah kendaraan'],
        'master.vehicles.updated' => ['master', 'Mengubah kendaraan'],
        'master.vehicles.deleted' => ['master', 'Menghapus kendaraan'],
        'master.locations.created' => ['master', 'Menambah lokasi'],
        'master.locations.updated' => ['master', 'Mengubah lokasi'],
        'master.locations.deleted' => ['master', 'Menghapus lokasi'],
        'attendance.return_reassigned' => ['clock-out', 'Mengganti pihak Clock Out'],
        'attendance.corrected' => ['attendance', 'Mengoreksi jam absensi'],
        'attendance.return.accepted_as_reasonable' => ['attendance', 'Menandai selisih sebagai wajar'],
        'attendance.return.reopened' => ['attendance', 'Membuka kembali tinjauan selisih'],
        'attendance.reviewed' => ['attendance', 'Meninjau absensi'],
        'report_schedule.updated' => ['reports', 'Mengubah jadwal email laporan'],
        'smtp_settings.updated' => ['reports', 'Mengubah pengaturan SMTP'],
    ];

    /** @use HasFactory<AuditLogFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'before_values' => 'array',
            'after_values' => 'array',
            'occurred_at' => UtcDateTimeCast::class,
            'actor_user_id' => 'integer',
            'subject_id' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
