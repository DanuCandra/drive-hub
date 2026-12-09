{{-- Vuexy Logistics cards and report DataTables. --}}
@php($today = now('Asia/Jakarta'))
<section id="admin-attendance-report-monthly-detail"
    data-url="{{ route('api.v1.admin.reports.attendance.monthly.driver', ['driver' => $monthlyReportDriver->id]) }}"
    data-detail-url="{{ route('admin.reports.monthly.session', ['role' => $role, 'driver' => $monthlyReportDriver->id, 'attendance' => '__id__']) }}">
    <a class="btn btn-outline-primary mb-6" data-report-back href="{{ route('admin.workspace', ['role' => $role, 'section' => 'reports-monthly']) }}">
        <i class="icon-base ti tabler-arrow-left icon-18px me-2" aria-hidden="true"></i>Kembali ke Rekap Bulanan
    </a>
    <div class="card mb-6">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-4">
            <div class="d-flex align-items-center gap-3">
                <div class="avatar"><span class="avatar-initial rounded bg-label-primary"><i class="icon-base ti tabler-user icon-24px" aria-hidden="true"></i></span></div>
                <div><h5 class="mb-1">{{ $monthlyReportDriver->user->name }}</h5><span class="text-body-secondary">{{ $monthlyReportDriver->user->nik }}</span></div>
            </div>
            <span class="text-heading fw-medium" data-report-range></span>
        </div>
    </div>
    <div class="row g-6 mb-6">
        @foreach ([
            ['data-report-total', 'Total waktu kerja', 'clock', 'primary'],
            ['data-report-work-days', 'Hari kerja selesai', 'calendar-check', 'success'],
            ['data-report-completed', 'Sesi selesai', 'circle-check', 'info'],
            ['data-report-open-days', 'Sesi terbuka', 'logout', 'warning'],
        ] as [$hook, $label, $icon, $tone])
            <div class="col-sm-6 col-xl-3">
                <div class="card card-border-shadow-{{ $tone }} h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-2">
                            <div class="avatar me-4"><span class="avatar-initial rounded bg-label-{{ $tone }}"><i class="icon-base ti tabler-{{ $icon }} icon-28px" aria-hidden="true"></i></span></div>
                            <div class="h4 mb-0" {{ $hook }}>—</div>
                        </div>
                        <p class="mb-0">{{ $label }}</p>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="card mb-6">
        <div class="card-body">
            <form class="row g-4 align-items-end" data-report-filter>
                <div class="col-sm-4 col-xl-3"><label for="report-detail-from" class="form-label">Tanggal mulai</label><input class="form-control" id="report-detail-from" name="date_from" type="date" value="{{ $today->copy()->startOfMonth()->toDateString() }}" required></div>
                <div class="col-sm-4 col-xl-3"><label for="report-detail-to" class="form-label">Tanggal akhir</label><input class="form-control" id="report-detail-to" name="date_to" type="date" value="{{ $today->copy()->endOfMonth()->toDateString() }}" required></div>
                <div class="col-sm-auto d-flex gap-2 flex-wrap">
                    <button class="btn btn-primary" type="submit">Tampilkan</button>
                    @can('reports.monthly.export')
                        <button class="btn btn-label-secondary" type="button" data-report-export="{{ route('api.v1.admin.reports.attendance.monthly.driver.export', ['driver' => $monthlyReportDriver->id]) }}" disabled>
                            <i class="icon-base ti tabler-download icon-18px me-2" aria-hidden="true"></i><span>Unduh Excel</span>
                        </button>
                    @endcan
                </div>
            </form>
        </div>
    </div>
    <section class="card mb-6 d-none" data-report-breakdown hidden aria-labelledby="report-months-title">
        <div class="card-header"><h5 class="card-title mb-0" id="report-months-title">Total per bulan</h5></div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead class="border-top"><tr><th scope="col">Bulan</th><th scope="col">Hari kerja</th><th scope="col">Sesi selesai</th><th scope="col">Sesi terbuka</th><th scope="col">Waktu kerja</th></tr></thead>
                <tbody data-report-months></tbody>
            </table>
        </div>
    </section>
    <section class="card" aria-labelledby="report-days-title">
        <div class="card-header"><h5 class="card-title mb-0" id="report-days-title">Rincian per hari</h5></div>
        <div class="p-6 placeholder-glow" data-report-loading role="status">
            <span class="visually-hidden">Memuat rincian per hari…</span>
            @foreach(range(1, 4) as $row)<span class="placeholder col-12 mb-3 py-2" aria-hidden="true"></span>@endforeach
        </div>
        <div class="alert alert-danger mx-6 mt-4 d-none" data-report-error role="alert" hidden><p class="mb-3" data-report-message></p><button class="btn btn-sm btn-label-danger" data-report-retry type="button">Coba lagi</button></div>
        <div class="card-datatable d-none" data-report-table>
            <table class="table table-sm align-middle">
                <caption class="visually-hidden">Jam masuk dan pulang yang diakui per hari (WIB)</caption>
                <thead class="border-top"><tr><th></th><th>Tanggal</th><th>Clock In (WIB)</th><th>Clock Out (WIB)</th><th>Waktu kerja</th><th>Status</th><th>Ditutup oleh</th><th>Aksi</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </section>
</section>
