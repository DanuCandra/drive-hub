{{-- Vuexy app-user-list filters and DataTables. --}}
@php($today = now('Asia/Jakarta'))
@php($monthly = $section === 'reports-monthly')
<section class="card" id="admin-attendance-report"
    data-period="{{ $monthly ? 'monthly' : 'daily' }}"
    data-url="{{ route('api.v1.admin.reports.attendance', ['period' => $monthly ? 'monthly' : 'daily']) }}"
    data-detail-url="{{ $monthly
        ? route('admin.reports.monthly.show', ['role' => $role, 'driver' => '__id__'])
        : route('admin.reports.show', ['role' => $role, 'attendance' => '__id__']) }}">
    @if ($monthly)
        <div class="card-header border-bottom">
            <form class="row g-4 align-items-end" data-report-filter>
                <div class="col-sm-4 col-xl-3"><label for="report-monthly-from" class="form-label">Tanggal mulai</label><input class="form-control" id="report-monthly-from" name="date_from" type="date" value="{{ $today->copy()->startOfMonth()->toDateString() }}" required></div>
                <div class="col-sm-4 col-xl-3"><label for="report-monthly-to" class="form-label">Tanggal akhir</label><input class="form-control" id="report-monthly-to" name="date_to" type="date" value="{{ $today->copy()->endOfMonth()->toDateString() }}" required></div>
                <div class="col-sm-auto d-flex gap-2 flex-wrap">
                    <button class="btn btn-primary" type="submit">Tampilkan</button>
                    @can('reports.monthly.export')
                        <button class="btn btn-label-secondary" type="button" data-report-export="{{ route('api.v1.admin.reports.attendance.export', ['period' => 'monthly']) }}" disabled>
                            <i class="icon-base ti tabler-download icon-18px me-2" aria-hidden="true"></i><span>Unduh Excel</span>
                        </button>
                    @endcan
                </div>
            </form>
        </div>
        <div class="px-6 pt-5 pb-1 d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <h5 class="mb-0">Rekap per Driver</h5>
            <p class="mb-0 text-body-secondary">Total waktu kerja <strong class="text-heading ms-1" data-report-total>—</strong></p>
        </div>
        <div class="p-6 placeholder-glow" data-report-loading role="status">
            <span class="visually-hidden">Memuat rekap bulanan…</span>
            @foreach(range(1, 4) as $row)<span class="placeholder col-12 mb-3 py-2" aria-hidden="true"></span>@endforeach
        </div>
        <div class="alert alert-danger mx-6 mt-4 d-none" data-report-error role="alert" hidden><p class="mb-3" data-report-message></p><button class="btn btn-sm btn-label-danger" data-report-retry type="button">Coba lagi</button></div>
        <div class="card-datatable d-none" data-report-table>
            <table class="table table-sm align-middle">
                <caption class="visually-hidden">Jumlah hari dan waktu kerja per Driver dalam rentang tanggal terpilih</caption>
                <thead class="border-top"><tr><th></th><th>Driver</th><th>Hari kerja</th><th>Sesi terbuka</th><th>Total waktu kerja</th><th>Aksi</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    @else
        <div class="card-header border-bottom">
            <form class="row g-4 align-items-end" data-report-filter>
                <div class="col-sm-4 col-xl-3"><label for="report-date-from" class="form-label">Tanggal mulai</label><input class="form-control" id="report-date-from" name="date_from" type="date" value="{{ $today->toDateString() }}" required></div>
                <div class="col-sm-4 col-xl-3"><label for="report-date-to" class="form-label">Tanggal akhir</label><input class="form-control" id="report-date-to" name="date_to" type="date" value="{{ $today->toDateString() }}" min="{{ $today->toDateString() }}" required></div>
                <div class="col-sm-auto d-flex gap-2 flex-wrap">
                    <button class="btn btn-primary" type="submit">Tampilkan</button>
                    @can('reports.export')
                        <button class="btn btn-label-secondary" type="button" data-report-export="{{ route('api.v1.admin.reports.attendance.export', ['period' => 'daily']) }}" disabled>
                            <i class="icon-base ti tabler-download icon-18px me-2" aria-hidden="true"></i><span>Unduh Excel</span>
                        </button>
                    @endcan
                </div>
            </form>
        </div>
        <div class="px-6 pt-5 pb-1 d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <h5 class="mb-0">Rekap harian</h5>
            <div class="d-flex flex-wrap gap-3 align-items-center">
                <span class="badge bg-label-warning" data-report-open>— sesi terbuka</span>
                <span class="badge bg-label-success" data-report-closed>— sesi selesai</span>
                <p class="mb-0 text-body-secondary">Total waktu kerja <strong class="text-heading ms-1" data-report-total>—</strong></p>
            </div>
        </div>
        <div class="p-6 placeholder-glow" data-report-loading role="status">
            <span class="visually-hidden">Memuat rekap harian…</span>
            @foreach(range(1, 4) as $row)<span class="placeholder col-12 mb-3 py-2" aria-hidden="true"></span>@endforeach
        </div>
        <div class="alert alert-danger mx-6 mt-4 d-none" data-report-error role="alert" hidden><p class="mb-3" data-report-message></p><button class="btn btn-sm btn-label-danger" data-report-retry type="button">Coba lagi</button></div>
        <div class="card-datatable d-none" data-report-table>
            <table class="table table-sm align-middle">
                <caption class="visually-hidden">Jam masuk dan pulang yang diakui (WIB)</caption>
                <thead class="border-top"><tr><th></th><th>Tanggal</th><th>Driver</th><th>Clock In (WIB)</th><th>Clock Out (WIB)</th><th>Waktu kerja</th><th>Status</th><th>Ditutup oleh</th><th>Aksi</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    @endif
</section>
