<?php

namespace App;

class AdminPermissions
{
    /** @return array<string, array{label:string, category:string, actions:array<string,string>}> */
    public static function groups(): array
    {
        $crud = ['view' => 'Lihat', 'create' => 'Tambah', 'edit' => 'Edit', 'delete' => 'Hapus'];

        return [
            'dashboard' => ['label' => 'Ringkasan', 'category' => 'Utama', 'actions' => ['view' => 'Lihat']],
            'services' => ['label' => 'Layanan Hari Ini', 'category' => 'Operasional', 'actions' => ['view' => 'Lihat']],
            'attendance' => ['label' => 'Absensi Driver', 'category' => 'Operasional', 'actions' => ['view' => 'Lihat', 'edit' => 'Edit', 'review' => 'Tinjau']],
            'master.accounts' => ['label' => 'Akun', 'category' => 'Master Data', 'actions' => $crud],
            'master.drivers' => ['label' => 'Driver', 'category' => 'Master Data', 'actions' => $crud],
            'master.passengers' => ['label' => 'User', 'category' => 'Master Data', 'actions' => $crud],
            'master.standards' => ['label' => 'Standar waktu User', 'category' => 'Master Data', 'actions' => $crud],
            'master.vehicles' => ['label' => 'Kendaraan', 'category' => 'Master Data', 'actions' => $crud],
            'master.locations' => ['label' => 'Lokasi', 'category' => 'Master Data', 'actions' => $crud],
            'reports' => ['label' => 'Laporan', 'category' => 'Laporan', 'actions' => ['view' => 'Lihat', 'export' => 'Ekspor']],
            'access' => ['label' => 'Role & Hak Akses', 'category' => 'Sistem', 'actions' => ['view' => 'Lihat']],
            'audit' => ['label' => 'Audit Log', 'category' => 'Sistem', 'actions' => ['view' => 'Lihat']],
            'settings' => ['label' => 'Jadwal Email Laporan', 'category' => 'Pengaturan', 'actions' => ['view' => 'Lihat', 'edit' => 'Edit']],
        ];
    }

    /** @return list<string> */
    public static function abilities(): array
    {
        $abilities = [];
        foreach (self::groups() as $group => $definition) {
            foreach (array_keys($definition['actions']) as $action) {
                $abilities[] = $group.'.'.$action;
            }
        }

        return $abilities;
    }
}
