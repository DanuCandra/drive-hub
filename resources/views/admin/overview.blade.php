{{-- Vuexy app-logistics-dashboard: card border shadow, shipment statistics, delivery exceptions, and route table. --}}
<div id="admin-summary" data-url="{{ route('api.v1.admin.overview') }}" aria-busy="true"
    @can('attendance.view')
        data-attendance-url="{{ route('admin.attendance.show', ['role' => $role, 'attendance' => '__id__']) }}"
    @endcan
>
    <div data-summary-state="loading" class="row g-6 placeholder-glow" role="status">
        <span class="visually-hidden">Memuat ringkasan…</span>
        @foreach (range(1, 4) as $placeholder)
            <div class="col-lg-3 col-sm-6"><div class="card h-100"><div class="card-body"><span class="placeholder col-8 py-6" aria-hidden="true"></span></div></div></div>
        @endforeach
        @can('attendance.view')
            @foreach (['col-xl-8', 'col-xl-4'] as $width)
                <div class="{{ $width }}"><div class="card h-100"><div class="card-body"><span class="placeholder col-12 py-12" aria-hidden="true"></span></div></div></div>
            @endforeach
        @endcan
    </div>
    <div data-summary-state="error" class="alert alert-danger d-none" role="alert" hidden>
        <p data-summary-error></p><button class="btn btn-primary" type="button" data-summary-retry>Coba lagi</button>
    </div>
    <div data-summary-state="ready" class="d-none" hidden>
        @php
            $cards = auth()->user()->can('attendance.view')
                ? [
                    'working' => ['Sedang bekerja', 'steering-wheel', 'primary', null],
                    'completed_today' => ['Selesai hari ini', 'circle-check', 'info', null],
                    'early_pending' => ['Absen awal menunggu', 'clock', 'warning', '7 hari terakhir'],
                    'return_attention' => ['Pulang perlu ditinjau', 'alert-triangle', 'danger', '7 hari terakhir'],
                ]
                : [
                    'drivers' => ['Driver', 'user', 'primary', null],
                    'users' => ['User', 'users', 'info', null],
                    'vehicles' => ['Kendaraan', 'car', 'warning', null],
                    'locations' => ['Lokasi', 'map-pin', 'success', null],
                ];
        @endphp
        <div class="row g-6 mb-6">
            @foreach ($cards as $key => [$label, $icon, $tone, $period])
                <div class="col-lg-3 col-sm-6">
                    <div class="card card-border-shadow-{{ $tone }} h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-center mb-2">
                                <div class="avatar me-4">
                                    <span class="avatar-initial rounded bg-label-{{ $tone }}"><i class="icon-base ti tabler-{{ $icon }} icon-28px" aria-hidden="true"></i></span>
                                </div>
                                <h4 class="mb-0" data-summary-value="{{ $key }}"></h4>
                            </div>
                            <p class="{{ $period ? 'mb-1' : 'mb-0' }}">{{ $label }}</p>
                            @if ($period)<p class="mb-0"><small class="text-body-secondary">{{ $period }}</small></p>@endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        @can('attendance.view')
            <div class="row g-6 mb-6">
                <div class="col-xl-8">
                    <section class="card h-100" aria-labelledby="overview-work-title">
                        <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-3">
                            <div class="card-title mb-0">
                                <h5 class="mb-1" id="overview-work-title">Waktu kerja harian</h5>
                                <p class="card-subtitle mb-0">Total <span id="overview-work-total"></span></p>
                            </div>
                            <span class="badge bg-label-primary">7 hari terakhir</span>
                        </div>
                        <div class="card-body">
                            <div id="overview-work-chart" aria-hidden="true"><div id="shipmentStatisticsChart"></div></div>
                            <ul id="overview-work-values" class="visually-hidden" aria-label="Waktu kerja per tanggal"></ul>
                            <p id="overview-work-empty" class="text-body-secondary text-center mb-0 py-6 d-none" hidden>Belum ada waktu kerja tercatat.</p>
                        </div>
                    </section>
                </div>
                <div class="col-xl-4">
                    <section class="card h-100" aria-labelledby="overview-review-title">
                        <div class="card-header d-flex align-items-center justify-content-between">
                            <div class="card-title mb-0"><h5 class="m-0 me-2" id="overview-review-title">Jenis pemeriksaan</h5></div>
                        </div>
                        <div class="card-body d-flex flex-column justify-content-center">
                            <div id="deliveryExceptionsChart" aria-hidden="true"></div>
                            <ul id="overview-review-values" class="visually-hidden" aria-label="Jumlah per jenis pemeriksaan"></ul>
                            <div id="overview-review-empty" class="text-center py-6 d-none" hidden>
                                <div class="avatar avatar-lg mx-auto mb-3">
                                    <span class="avatar-initial rounded bg-label-success"><i class="icon-base ti tabler-circle-check icon-32px" aria-hidden="true"></i></span>
                                </div>
                                <p class="text-heading fw-medium mb-1">Tidak ada pemeriksaan</p>
                                <small class="text-body-secondary">7 hari terakhir</small>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
            <section class="card" aria-labelledby="overview-attention-title">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="card-title mb-0"><h5 class="m-0 me-2" id="overview-attention-title">Perlu ditinjau</h5><p class="card-subtitle mt-1 mb-0" id="overview-attention-period">7 hari terakhir</p></div>
                    <a class="btn btn-label-primary" href="{{ route('admin.workspace', ['role' => $role, 'section' => 'attendance']) }}">Absensi Driver<i class="icon-base ti tabler-chevron-right icon-16px ms-1" aria-hidden="true"></i></a>
                </div>
                <div class="card-datatable border-top">
                    <table class="dt-route-vehicles table align-middle" id="overview-attention-table">
                        <caption class="visually-hidden">Absensi yang perlu ditinjau</caption>
                        <thead class="border-top"><tr><th><span class="visually-hidden">Rincian</span></th><th>Tanggal</th><th>Driver</th><th>Pemeriksaan</th><th>Aksi</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </section>
        @endcan
    </div>
</div>
