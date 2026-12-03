{{-- Vuexy Logistics statistics cards and Bootstrap report table. --}}
<section id="admin-attendance-report-detail" data-url="{{ route('api.v1.admin.reports.attendance.show', ['attendance' => $reportDetailId]) }}" aria-busy="true">
    <a class="btn btn-outline-primary mb-6" data-report-back href="{{ route('admin.workspace', ['role' => $role, 'section' => 'reports']) }}">
        <i class="icon-base ti tabler-arrow-left icon-18px me-2" aria-hidden="true"></i><span>Kembali ke Laporan</span>
    </a>
    <div class="row g-6 placeholder-glow" data-report-detail-state="loading" role="status">
        <span class="visually-hidden">Memuat detail laporan…</span>
        @foreach(range(1, 3) as $placeholder)
            <div class="col-md-4"><div class="card"><div class="card-body"><span class="placeholder col-8 py-6" aria-hidden="true"></span></div></div></div>
        @endforeach
    </div>
    <div class="alert alert-danger d-none" data-report-detail-state="error" role="alert" hidden>
        <p data-report-detail-error></p><button type="button" class="btn btn-primary" data-report-detail-retry>Coba lagi</button>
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
                ['start', 'Jam masuk yang diakui (WIB)', 'login', 'info'],
                ['end', 'Jam pulang yang diakui (WIB)', 'logout', 'success'],
                ['duration', 'Waktu kerja', 'clock', 'primary'],
            ] as [$key, $label, $icon, $tone])
                <div class="col-md-4">
                    <div class="card card-border-shadow-{{ $tone }} h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-center mb-2">
                                <div class="avatar me-4"><span class="avatar-initial rounded bg-label-{{ $tone }}"><i class="icon-base ti tabler-{{ $icon }} icon-28px" aria-hidden="true"></i></span></div>
                                <div class="h4 mb-0" data-report-detail-value="{{ $key }}"></div>
                            </div>
                            <p class="mb-0">{{ $label }}</p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <section class="card mb-6" aria-labelledby="report-comparison-title">
            <div class="card-header"><h5 id="report-comparison-title" class="card-title mb-0">Dasar perhitungan waktu kerja</h5></div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead class="border-top"><tr><th scope="col">Keterangan</th><th scope="col">Tercatat</th><th scope="col">Dihitung sistem</th><th scope="col">Diakui di laporan</th></tr></thead>
                    <tbody data-report-detail-value="times"></tbody>
                </table>
            </div>
        </section>
        <section class="card mb-6 d-none" data-report-map-panel hidden aria-labelledby="report-map-title" aria-busy="false">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h5 id="report-map-title" class="card-title mb-0">Peta kegiatan</h5>
                <small class="text-body-secondary d-none" data-report-map-zoom-hint hidden>Ctrl + scroll untuk zoom</small>
            </div>
            <div class="card-body pt-0">
                <div class="placeholder-glow d-none" data-report-map-loading role="status" hidden>
                    <span class="visually-hidden">Memuat peta…</span><span class="placeholder col-12 py-6" aria-hidden="true"></span>
                </div>
                <p class="text-body-secondary mb-0 d-none" data-report-map-empty hidden>Belum ada koordinat GPS yang tercatat.</p>
                <div class="leaflet-map rounded d-none" data-report-map role="region" aria-label="Peta titik GPS kegiatan" hidden></div>
                <div class="alert alert-warning d-none mt-3 mb-0" data-report-map-error role="alert" hidden>
                    <span>Peta belum dapat dimuat sepenuhnya.</span>
                    <button class="btn btn-sm btn-label-warning ms-2" data-report-map-retry type="button">Coba lagi</button>
                </div>
            </div>
        </section>
        <div class="row g-6 mb-6 align-items-start">
            <div class="col-xl-7 d-grid gap-6">
                <section class="card" aria-labelledby="report-activity-title">
                    <div class="card-header"><h5 id="report-activity-title" class="card-title mb-0">Rangkaian kegiatan</h5></div>
                    <div class="card-body pt-2" data-report-detail-value="timeline"></div>
                </section>
                <section class="card d-none" data-report-section="revisions" hidden aria-labelledby="report-revisions-title">
                    <div class="card-header"><h5 id="report-revisions-title" class="card-title mb-0">Riwayat koreksi jam</h5></div>
                    <div class="card-body pt-0" data-report-detail-value="revisions"></div>
                </section>
            </div>
            <div class="col-xl-5 d-grid gap-6">
                <section class="card" aria-labelledby="report-services-title">
                    <div class="card-header"><h5 id="report-services-title" class="card-title mb-0">Pengantaran</h5></div>
                    <div class="card-body pt-0" data-report-detail-value="services"></div>
                </section>
                <section class="card d-none" data-report-section="return" hidden aria-labelledby="report-return-title">
                    <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
                        <h5 id="report-return-title" class="card-title mb-0">Pemeriksaan pulang</h5><div data-report-detail-value="return-status"></div>
                    </div>
                    <div class="card-body pt-0" data-report-detail-value="return"></div>
                </section>
                <section class="card d-none" data-report-section="early" hidden aria-labelledby="report-early-title">
                    <div class="card-header"><h5 id="report-early-title" class="card-title mb-0">Pengajuan absen awal</h5></div>
                    <div class="card-body pt-0" data-report-detail-value="early"></div>
                </section>
                <section class="card d-none" data-report-section="notes" hidden aria-labelledby="report-notes-title">
                    <div class="card-header"><h5 id="report-notes-title" class="card-title mb-0">Catatan Driver</h5></div>
                    <div class="card-body pt-0" data-report-detail-value="notes"></div>
                </section>
                <section class="card d-none" data-report-section="reviews" hidden aria-labelledby="report-reviews-title">
                    <div class="card-header"><h5 id="report-reviews-title" class="card-title mb-0">Riwayat peninjauan</h5></div>
                    <div class="card-body pt-0" data-report-detail-value="reviews"></div>
                </section>
            </div>
        </div>
    </div>
</section>
