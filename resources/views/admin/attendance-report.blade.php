{{-- Vuexy nav-pills, app-user-list filters, and bundled DataTables. --}}
@php($today = now('Asia/Jakarta'))
<section class="card" id="admin-attendance-report"
    data-daily-url="{{ route('api.v1.admin.reports.attendance', ['period' => 'daily']) }}"
    data-monthly-url="{{ route('api.v1.admin.reports.attendance', ['period' => 'monthly']) }}"
    data-detail-url="{{ route('admin.reports.show', ['role' => $role, 'attendance' => '__id__']) }}"
    data-monthly-detail-url="{{ route('admin.reports.monthly.show', ['role' => $role, 'driver' => '__id__']) }}"
>
    <div class="card-header pb-0">
        <ul class="nav nav-pills gap-2" role="tablist" aria-label="Jenis rekap">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="report-daily-tab" type="button" role="tab" data-bs-toggle="pill" data-bs-target="#report-daily" aria-controls="report-daily" aria-selected="true">Harian</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="report-monthly-tab" type="button" role="tab" data-bs-toggle="pill" data-bs-target="#report-monthly" aria-controls="report-monthly" aria-selected="false">Bulanan</button>
            </li>
        </ul>
    </div>
    <div class="tab-content px-0 pb-0">
        <div class="tab-pane fade show active" id="report-daily" role="tabpanel" aria-labelledby="report-daily-tab">
            <div class="card-body border-bottom">
                <form class="row g-4 align-items-end" data-report-filter>
                    <div class="col-sm-4 col-xl-3"><label for="report-date-from" class="form-label">Tanggal mulai</label><input class="form-control" id="report-date-from" name="date_from" type="date" value="{{ $today->toDateString() }}" required></div>
                    <div class="col-sm-4 col-xl-3"><label for="report-date-to" class="form-label">Tanggal akhir</label><input class="form-control" id="report-date-to" name="date_to" type="date" value="{{ $today->toDateString() }}" min="{{ $today->toDateString() }}" required></div>
                    <div class="col-sm-auto d-flex gap-2 flex-wrap">
                        <button class="btn btn-primary" type="submit">Tampilkan</button>
                        @can('reports.export')
                            <button class="btn btn-label-secondary" type="button" data-report-export="{{ route('api.v1.admin.reports.attendance.export', ['period' => 'daily']) }}" disabled><i class="icon-base ti tabler-download icon-18px me-1" aria-hidden="true"></i><span>Unduh Excel</span></button>
                        @endcan
                    </div>
                </form>
            </div>
            <div class="px-6 pt-5 pb-1 d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <h5 class="mb-0">Rekap harian</h5>
                <p class="mb-0 text-body-secondary">Total waktu kerja <strong class="text-heading ms-1" data-report-total>—</strong></p>
            </div>
            <div class="p-6 placeholder-glow" data-report-loading role="status">
                <span class="visually-hidden">Memuat rekap harian…</span>
                @foreach(range(1, 4) as $row)<span class="placeholder col-12 mb-3 py-2" aria-hidden="true"></span>@endforeach
            </div>
            <div class="alert alert-danger mx-6 mt-4 d-none" data-report-error role="alert" hidden><p data-report-message></p><button class="btn btn-primary" data-report-retry type="button">Coba lagi</button></div>
            <div class="card-datatable d-none" data-report-table>
                <table class="table table-sm align-middle">
                    <caption class="visually-hidden">Jam masuk dan pulang yang diakui (WIB)</caption>
                    <thead class="border-top"><tr><th></th><th>Tanggal</th><th>Driver</th><th>Masuk (WIB)</th><th>Pulang (WIB)</th><th>Waktu kerja</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
        <div class="tab-pane fade" id="report-monthly" role="tabpanel" aria-labelledby="report-monthly-tab">
            <div class="card-body border-bottom">
                <form class="row g-4 align-items-end" data-report-filter>
                    <div class="col-sm-4 col-xl-3"><label for="report-monthly-from" class="form-label">Tanggal mulai</label><input class="form-control" id="report-monthly-from" name="date_from" type="date" value="{{ $today->copy()->startOfMonth()->toDateString() }}" required></div>
                    <div class="col-sm-4 col-xl-3"><label for="report-monthly-to" class="form-label">Tanggal akhir</label><input class="form-control" id="report-monthly-to" name="date_to" type="date" value="{{ $today->copy()->endOfMonth()->toDateString() }}" required></div>
                    <div class="col-sm-auto d-flex gap-2 flex-wrap">
                        <button class="btn btn-primary" type="submit">Tampilkan</button>
                        @can('reports.export')
                            <button class="btn btn-label-secondary" type="button" data-report-export="{{ route('api.v1.admin.reports.attendance.export', ['period' => 'monthly']) }}" disabled><i class="icon-base ti tabler-download icon-18px me-1" aria-hidden="true"></i><span>Unduh Excel</span></button>
                        @endcan
                    </div>
                </form>
            </div>
            <div class="px-6 pt-5 pb-1 d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <h5 class="mb-0">Rekap bulanan</h5>
                <p class="mb-0 text-body-secondary">Total waktu kerja <strong class="text-heading ms-1" data-report-total>—</strong></p>
            </div>
            <div class="p-6 placeholder-glow" data-report-loading role="status">
                <span class="visually-hidden">Memuat rekap bulanan…</span>
                @foreach(range(1, 4) as $row)<span class="placeholder col-12 mb-3 py-2" aria-hidden="true"></span>@endforeach
            </div>
            <div class="alert alert-danger mx-6 mt-4 d-none" data-report-error role="alert" hidden><p data-report-message></p><button class="btn btn-primary" data-report-retry type="button">Coba lagi</button></div>
            <div class="card-datatable d-none" data-report-table>
                <table class="table table-sm align-middle">
                    <caption class="visually-hidden">Jumlah hari dan waktu kerja per Driver dalam rentang tanggal terpilih</caption>
                    <thead class="border-top"><tr><th></th><th>Driver</th><th>Hari kerja</th><th>Waktu kerja</th><th>Aksi</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</section>
