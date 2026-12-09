@php($monthlySession = isset($monthlyReportDriverId))
<section id="admin-attendance-report-detail" data-url="{{ $monthlySession
    ? route('api.v1.admin.reports.attendance.monthly.session', ['driver' => $monthlyReportDriverId, 'attendance' => $reportDetailId])
    : route('api.v1.admin.reports.attendance.show', ['attendance' => $reportDetailId]) }}" aria-busy="true">
    <a class="btn btn-outline-primary mb-6" data-report-back href="{{ $monthlySession
        ? route('admin.reports.monthly.show', ['role' => $role, 'driver' => $monthlyReportDriverId])
        : route('admin.workspace', ['role' => $role, 'section' => 'reports']) }}">
        <i class="icon-base ti tabler-arrow-left icon-18px me-2" aria-hidden="true"></i><span>{{ $monthlySession ? 'Kembali ke Rekap Driver' : 'Kembali ke Laporan' }}</span>
    </a>
    <div class="row g-6 placeholder-glow" data-report-detail-state="loading" role="status">
        <span class="visually-hidden">Memuat detail laporan…</span>
        @foreach(range(1, 3) as $placeholder)
            <div class="col-md-4"><div class="card"><div class="card-body"><span class="placeholder col-8 py-6" aria-hidden="true"></span></div></div></div>
        @endforeach
    </div>
    <div class="alert alert-warning d-none" data-report-detail-state="empty" role="status" hidden>Laporan ini tidak ditemukan.</div>
    <div class="alert alert-danger d-none" data-report-detail-state="error" role="alert" hidden>
        <p class="mb-3" data-report-detail-error></p><button type="button" class="btn btn-sm btn-label-danger" data-report-detail-retry>Coba lagi</button>
    </div>
    <div class="d-none" data-report-detail-state="ready" hidden>
        <div class="card mb-6">
            <div class="card-body d-flex align-items-center justify-content-between flex-wrap gap-4">
                <div class="d-flex align-items-center gap-3">
                    <div class="avatar"><span class="avatar-initial rounded bg-label-primary"><i class="icon-base ti tabler-user icon-24px" aria-hidden="true"></i></span></div>
                    <div><h5 class="mb-1" data-report-detail-value="driver"></h5><span class="text-body-secondary" data-report-detail-value="nik"></span></div>
                </div>
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <time class="text-heading fw-medium" data-report-detail-value="date"></time>
                    <span class="badge" data-report-detail-value="status"></span>
                </div>
            </div>
        </div>
        <div class="row g-6 mb-6">
            @foreach ([
                ['start', 'Clock In (WIB)', 'login', 'info'],
                ['end', 'Clock Out (WIB)', 'logout', 'success'],
                ['duration', 'Waktu kerja', 'clock', 'primary'],
            ] as [$key, $label, $icon, $tone])
                <div class="col-md-4">
                    <div class="card card-border-shadow-{{ $tone }} h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-center mb-2">
                                <div class="avatar me-4"><span class="avatar-initial rounded bg-label-{{ $tone }}"><i class="icon-base ti tabler-{{ $icon }} icon-28px" aria-hidden="true"></i></span></div>
                                <div><p class="mb-1">{{ $label }}</p><div class="h4 mb-0" data-report-detail-value="{{ $key }}"></div></div>
                            </div>
                            <p class="text-body-secondary mb-0" data-report-detail-value="{{ $key }}-context"></p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <section class="card mb-6" aria-labelledby="report-events-title">
            <div class="card-header"><h5 id="report-events-title" class="card-title mb-0">Rincian pencatatan</h5></div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead class="border-top"><tr><th scope="col">Kegiatan</th><th scope="col">Waktu asli (WIB)</th><th scope="col">Waktu di laporan (WIB)</th><th scope="col">Lokasi</th><th scope="col">Dicatat oleh</th><th scope="col">Diterima sistem (WIB)</th></tr></thead>
                    <tbody data-report-detail-value="events"></tbody>
                </table>
            </div>
        </section>
        <div class="row g-6 mb-6 align-items-start">
            <div class="col-xl-5">
                <section class="card" aria-labelledby="report-drive-in-title">
                    <div class="card-header"><h5 id="report-drive-in-title" class="card-title mb-0">Drive In Pulang</h5></div>
                    <div class="card-body pt-0" data-report-detail-value="assignments"></div>
                </section>
            </div>
            <div class="col-xl-7">
                <section class="card" aria-labelledby="report-revisions-title">
                    <div class="card-header"><h5 id="report-revisions-title" class="card-title mb-0">Riwayat koreksi jam</h5></div>
                    <div data-report-detail-value="revisions"></div>
                </section>
            </div>
        </div>
        @can('attendance.view')
            <x-admin.attendance-map heading-id="report-map-title" title="Peta lokasi absensi" class="mb-6" />
            <section class="card mb-6" aria-labelledby="report-evidence-title">
                <div class="card-header"><h5 id="report-evidence-title" class="card-title mb-0">Bukti lokasi</h5></div>
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead class="border-top"><tr><th scope="col">Kegiatan</th><th scope="col">Sumber</th><th scope="col">Koordinat</th><th scope="col">Akurasi GPS</th><th scope="col">Jarak dari titik lokasi</th><th scope="col">Radius</th><th scope="col">Waktu GPS (WIB)</th></tr></thead>
                        <tbody data-report-detail-value="evidence"></tbody>
                    </table>
                </div>
            </section>
        @endcan
    </div>
</section>
