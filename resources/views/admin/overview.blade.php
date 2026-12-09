{{-- Vuexy Dashboard: Card Border Shadow KPI, Single Bar Chart (CRM), Donut Chart (Logistics), Popular Ranking (Academy), Active Progress List (CRM), 2-Tab Timeline & Route DataTable (Logistics). --}}
@php
    $user = auth()->user();
    $hasAttendance = $user->can('attendance.view');
    $hasServices = $user->can('services.view');
    $hasReports = $user->can('reports.view');
    $hasMonthlyReports = $user->can('reports.monthly.view');
    $rangeOptions = [
        '7d' => '7 Hari',
        '14d' => '14 Hari',
        '30d' => '30 Hari',
        'month' => 'Bulan Ini',
    ];
@endphp
<div id="admin-summary"
    data-url="{{ route('api.v1.admin.overview') }}"
    @if ($hasAttendance)
        data-summary-operations
        data-detail-url="{{ route('admin.attendance.show', ['role' => $role, 'attendance' => '__id__']) }}"
    @endif
    @if ($hasMonthlyReports)
        data-monthly-driver-url="{{ route('admin.reports.monthly.show', ['role' => $role, 'driver' => '__id__']) }}"
    @endif
    aria-busy="true"
>
    {{-- Loading Skeleton --}}
    <div data-summary-state="loading" class="row g-6 placeholder-glow" role="status">
        <span class="visually-hidden">Memuat dashboard</span>
        @for ($i = 0; $i < 4; $i++)
            <div class="col-lg-3 col-sm-6">
                <div class="card h-100">
                    <div class="card-body">
                        <span class="placeholder col-5 mb-3" aria-hidden="true"></span>
                        <span class="placeholder col-8 mb-2" aria-hidden="true"></span>
                        <span class="placeholder col-6" aria-hidden="true"></span>
                    </div>
                </div>
            </div>
        @endfor
        @if ($hasAttendance)
            <div class="col-xxl-8 col-lg-7">
                <div class="card h-100"><div class="card-body"><span class="placeholder col-12 py-12" aria-hidden="true"></span></div></div>
            </div>
            <div class="col-xxl-4 col-lg-5">
                <div class="card h-100"><div class="card-body"><span class="placeholder col-12 py-12" aria-hidden="true"></span></div></div>
            </div>
            <div class="col-xxl-4 col-lg-6">
                <div class="card h-100"><div class="card-body"><span class="placeholder col-12 py-12" aria-hidden="true"></span></div></div>
            </div>
            <div class="col-xxl-4 col-lg-6">
                <div class="card h-100"><div class="card-body"><span class="placeholder col-12 py-12" aria-hidden="true"></span></div></div>
            </div>
            <div class="col-xxl-4 col-lg-12">
                <div class="card h-100"><div class="card-body"><span class="placeholder col-12 py-12" aria-hidden="true"></span></div></div>
            </div>
            <div class="col-12">
                <div class="card"><div class="card-body"><span class="placeholder col-12 py-10" aria-hidden="true"></span></div></div>
            </div>
        @else
            <div class="col-lg-6">
                <div class="card h-100"><div class="card-body"><span class="placeholder col-12 py-10" aria-hidden="true"></span></div></div>
            </div>
            <div class="col-lg-6">
                <div class="card h-100"><div class="card-body"><span class="placeholder col-12 py-10" aria-hidden="true"></span></div></div>
            </div>
        @endif
    </div>

    {{-- Error State --}}
    <div data-summary-state="error" class="alert alert-danger d-none" role="alert" hidden>
        <p class="mb-3" data-summary-error></p>
        <button class="btn btn-sm btn-label-danger" type="button" data-summary-retry>Coba lagi</button>
    </div>

    {{-- Ready State --}}
    <div data-summary-state="ready" class="row g-6 d-none" hidden>
        @if ($hasAttendance)
            {{-- Toolbar Periode & Refresh --}}
            <div class="col-12">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge bg-label-primary" data-overview-period-badge>7 hari terakhir</span>
                        <small class="text-body-secondary" data-overview-dates></small>
                        <small class="text-body-secondary d-none d-sm-inline" aria-hidden="true">·</small>
                        <small class="text-body-secondary" data-overview-updated></small>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="btn-group btn-group-sm" role="group" aria-label="Pilih periode dashboard">
                            @foreach ($rangeOptions as $rangeKey => $rangeLabel)
                                <button
                                    type="button"
                                    class="btn {{ $rangeKey === '7d' ? 'btn-primary' : 'btn-label-primary' }}"
                                    data-overview-range="{{ $rangeKey }}"
                                    aria-pressed="{{ $rangeKey === '7d' ? 'true' : 'false' }}"
                                >{{ $rangeLabel }}</button>
                            @endforeach
                        </div>
                        <button type="button" class="btn btn-sm btn-label-secondary" data-overview-refresh>
                            <i class="icon-base ti tabler-refresh icon-xs me-1" aria-hidden="true"></i>Perbarui
                        </button>
                    </div>
                </div>
            </div>

            {{-- Row 1: 4 Kartu KPI Inti (Non-Teknis & Informatif) --}}
            <div class="col-lg-3 col-sm-6">
                <div class="card card-border-shadow-primary h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-2">
                            <div class="avatar me-4">
                                <span class="avatar-initial rounded bg-label-primary">
                                    <i class="icon-base ti tabler-steering-wheel icon-28px" aria-hidden="true"></i>
                                </span>
                            </div>
                            <h4 class="mb-0" data-kpi="open_total">0</h4>
                        </div>
                        <p class="mb-1">Driver sedang bertugas</p>
                        <p class="mb-0">
                            <span class="text-heading fw-medium me-2" data-kpi-sub="active_drivers_count">0 driver aktif</span>
                            <small class="text-body-secondary" data-kpi-note="vehicles_count">0 kendaraan</small>
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-sm-6">
                <div class="card card-border-shadow-warning h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-2">
                            <div class="avatar me-4">
                                <span class="avatar-initial rounded bg-label-warning">
                                    <i class="icon-base ti tabler-clock-pause icon-28px" aria-hidden="true"></i>
                                </span>
                            </div>
                            <h4 class="mb-0" data-kpi="waiting_total">0</h4>
                        </div>
                        <p class="mb-1">Menunggu absen pulang</p>
                        <p class="mb-0">
                            <span class="text-heading fw-medium me-2" data-kpi-sub="waiting_split">0 AST · 0 MESS</span>
                            <small class="text-body-secondary">antrean saat ini</small>
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-sm-6">
                <div class="card card-border-shadow-success h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-2">
                            <div class="avatar me-4">
                                <span class="avatar-initial rounded bg-label-success">
                                    <i class="icon-base ti tabler-circle-check icon-28px" aria-hidden="true"></i>
                                </span>
                            </div>
                            <h4 class="mb-0" data-kpi="completed_period">0</h4>
                        </div>
                        <p class="mb-1">Absensi selesai</p>
                        <p class="mb-0">
                            <span class="text-heading fw-medium me-2" data-kpi-sub="completed_today">0 hari ini</span>
                            <small class="text-body-secondary" data-kpi-note="period_short">7 hari terakhir</small>
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-sm-6">
                <div class="card card-border-shadow-info h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-2">
                            <div class="avatar me-4">
                                <span class="avatar-initial rounded bg-label-info">
                                    <i class="icon-base ti tabler-clock-hour-4 icon-28px" aria-hidden="true"></i>
                                </span>
                            </div>
                            <h4 class="mb-0" data-kpi="work_hours">0j 0m</h4>
                        </div>
                        <p class="mb-1">Total jam kerja</p>
                        <p class="mb-0">
                            <span class="text-heading fw-medium me-2" data-kpi-sub="avg_duration">—</span>
                            <small class="text-body-secondary">rata-rata per absensi</small>
                        </p>
                    </div>
                </div>
            </div>

            {{-- Row 2 Left: Single Bar Chart (Vuexy CRM Style — 1 Grafik Tunggal Bersih) --}}
            <div class="col-xxl-8 col-lg-7">
                <section class="card h-100" aria-labelledby="overview-trend-title">
                    <div class="card-header d-flex align-items-center justify-content-between gap-2">
                        <div class="card-title mb-0">
                            <h5 class="mb-1" id="overview-trend-title">Tren absensi harian</h5>
                            <p class="card-subtitle" data-trend-subtitle>Jumlah absensi driver per hari</p>
                        </div>
                        <div class="btn-group">
                            <button type="button" class="btn btn-label-primary" data-chart-range-label>7 Hari</button>
                            <button
                                type="button"
                                class="btn btn-label-primary dropdown-toggle dropdown-toggle-split"
                                data-bs-toggle="dropdown"
                                aria-expanded="false"
                            >
                                <span class="visually-hidden">Pilih rentang waktu</span>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                @foreach ($rangeOptions as $rangeKey => $rangeLabel)
                                    <li>
                                        <button type="button" class="dropdown-item" data-overview-range="{{ $rangeKey }}">{{ $rangeLabel }}</button>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                    <div class="card-body">
                        <div id="attendanceDailyBarChart" aria-hidden="true"></div>
                        <ul data-trend-values class="visually-hidden" aria-label="Jumlah absensi per tanggal"></ul>
                        <div class="text-center py-8 d-none" data-trend-empty hidden>
                            <div class="avatar avatar-lg mx-auto mb-3">
                                <span class="avatar-initial rounded bg-label-secondary">
                                    <i class="icon-base ti tabler-chart-bar icon-32px" aria-hidden="true"></i>
                                </span>
                            </div>
                            <p class="text-body-secondary mb-0">Belum ada data absensi pada periode ini.</p>
                        </div>
                    </div>
                </section>
            </div>

            {{-- Row 2 Right: Donut Chart AST vs MESS --}}
            <div class="col-xxl-4 col-lg-5">
                <section class="card h-100" aria-labelledby="overview-distribution-title">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <div class="card-title mb-0">
                            <h5 class="mb-1" id="overview-distribution-title">Tujuan absen pulang</h5>
                            <p class="card-subtitle" data-distribution-subtitle>Perbandingan pulang AST &amp; MESS</p>
                        </div>
                        <div class="dropdown">
                            <button
                                class="btn btn-text-secondary rounded-pill p-2 me-n1"
                                type="button"
                                id="returnDestinationMenu"
                                data-bs-toggle="dropdown"
                                aria-haspopup="true"
                                aria-expanded="false"
                                aria-label="Menu tujuan absen pulang"
                            >
                                <i class="icon-base ti tabler-dots-vertical icon-md text-body-secondary" aria-hidden="true"></i>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end" aria-labelledby="returnDestinationMenu">
                                <button class="dropdown-item" type="button" data-overview-refresh>Perbarui data</button>
                                @if ($hasReports)
                                    <a class="dropdown-item" href="{{ route('admin.workspace', ['role' => $role, 'section' => 'reports']) }}">Buka Laporan harian</a>
                                @endif
                                <a class="dropdown-item" href="{{ route('admin.workspace', ['role' => $role, 'section' => 'attendance']) }}">Lihat semua absensi</a>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div id="returnDestinationChart" aria-hidden="true"></div>
                        <ul data-distribution-values class="visually-hidden" aria-label="Perbandingan tujuan absen pulang"></ul>
                        <div class="text-center py-8 d-none" data-distribution-empty hidden>
                            <div class="avatar avatar-lg mx-auto mb-3">
                                <span class="avatar-initial rounded bg-label-secondary">
                                    <i class="icon-base ti tabler-chart-donut icon-32px" aria-hidden="true"></i>
                                </span>
                            </div>
                            <p class="text-body-secondary mb-0">Belum ada absensi pada periode ini.</p>
                        </div>
                    </div>
                </section>
            </div>

            {{-- Row 3 Left: Driver Teraktif (Vuexy Academy Popular Instructors) --}}
            <div class="col-xxl-4 col-lg-6">
                <section class="card h-100" aria-labelledby="overview-top-drivers-title">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <div class="card-title mb-0">
                            <h5 class="m-0 me-2" id="overview-top-drivers-title">Driver teraktif</h5>
                        </div>
                        <div class="dropdown">
                            <button
                                class="btn btn-text-secondary rounded-pill p-2 me-n1"
                                type="button"
                                id="topDriversMenu"
                                data-bs-toggle="dropdown"
                                aria-haspopup="true"
                                aria-expanded="false"
                                aria-label="Menu driver teraktif"
                            >
                                <i class="icon-base ti tabler-dots-vertical icon-md text-body-secondary" aria-hidden="true"></i>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end" aria-labelledby="topDriversMenu">
                                <button class="dropdown-item" type="button" data-overview-refresh>Perbarui data</button>
                                @if ($hasMonthlyReports)
                                    <a class="dropdown-item" href="{{ route('admin.workspace', ['role' => $role, 'section' => 'reports-monthly']) }}">Buka Rekap bulanan</a>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="px-5 py-3 border border-start-0 border-end-0">
                        <div class="d-flex justify-content-between align-items-center">
                            <p class="mb-0 text-uppercase small text-body-secondary fw-medium">Driver</p>
                            <p class="mb-0 text-uppercase small text-body-secondary fw-medium">Jam kerja</p>
                        </div>
                    </div>
                    <div class="card-body" data-top-drivers></div>
                </section>
            </div>

            {{-- Row 3 Center: Lokasi Paling Ramai (Vuexy CRM Active Projects) --}}
            <div class="col-xxl-4 col-lg-6">
                <section class="card h-100" aria-labelledby="overview-top-locations-title">
                    <div class="card-header d-flex justify-content-between">
                        <div class="card-title mb-0">
                            <h5 class="mb-1" id="overview-top-locations-title">Lokasi paling ramai</h5>
                            <p class="card-subtitle" data-top-locations-subtitle>Titik absen masuk &amp; pulang</p>
                        </div>
                        <div class="dropdown">
                            <button
                                class="btn btn-text-secondary rounded-pill p-2 me-n1"
                                type="button"
                                id="topLocationsMenu"
                                data-bs-toggle="dropdown"
                                aria-haspopup="true"
                                aria-expanded="false"
                                aria-label="Menu lokasi paling ramai"
                            >
                                <i class="icon-base ti tabler-dots-vertical icon-md text-body-secondary" aria-hidden="true"></i>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end" aria-labelledby="topLocationsMenu">
                                <button class="dropdown-item" type="button" data-overview-refresh>Perbarui data</button>
                                @can('master.locations.view')
                                    <a class="dropdown-item" href="{{ route('admin.workspace', ['role' => $role, 'section' => 'locations']) }}">Kelola Lokasi</a>
                                @endcan
                            </div>
                        </div>
                    </div>
                    <div class="card-body" data-top-locations></div>
                </section>
            </div>

            {{-- Row 3 Right: Aktivitas Absensi Terbaru (Vuexy Logistics 2-Tab Timeline) --}}
            <div class="col-xxl-4 col-lg-12">
                <section class="card h-100" aria-labelledby="overview-routes-title">
                    <div class="card-header d-flex justify-content-between">
                        <div class="card-title mb-0">
                            <h5 class="mb-1" id="overview-routes-title">Aktivitas terbaru</h5>
                            <p class="card-subtitle" data-routes-subtitle>Pantauan perjalanan driver</p>
                        </div>
                        <div class="dropdown">
                            <button
                                class="btn btn-text-secondary rounded-pill p-2 me-n1"
                                type="button"
                                id="routesTabMenu"
                                data-bs-toggle="dropdown"
                                aria-haspopup="true"
                                aria-expanded="false"
                                aria-label="Menu aktivitas terbaru"
                            >
                                <i class="icon-base ti tabler-dots-vertical icon-md text-body-secondary" aria-hidden="true"></i>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end" aria-labelledby="routesTabMenu">
                                <button class="dropdown-item" type="button" data-overview-refresh>Perbarui data</button>
                                @if ($hasServices)
                                    <a class="dropdown-item" href="{{ route('admin.workspace', ['role' => $role, 'section' => 'services']) }}">Buka Sesi aktif</a>
                                @endif
                                <a class="dropdown-item" href="{{ route('admin.workspace', ['role' => $role, 'section' => 'attendance']) }}">Buka Data absensi</a>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="nav-align-top">
                            <ul class="nav nav-tabs nav-fill rounded-0 timeline-indicator-advanced" role="tablist">
                                <li class="nav-item">
                                    <button
                                        type="button"
                                        class="nav-link active"
                                        id="overview-tab-active"
                                        role="tab"
                                        data-bs-toggle="tab"
                                        data-bs-target="#overview-routes-active"
                                        aria-controls="overview-routes-active"
                                        aria-selected="true"
                                    >Sedang bertugas</button>
                                </li>
                                <li class="nav-item">
                                    <button
                                        type="button"
                                        class="nav-link"
                                        id="overview-tab-completed"
                                        role="tab"
                                        data-bs-toggle="tab"
                                        data-bs-target="#overview-routes-completed"
                                        aria-controls="overview-routes-completed"
                                        aria-selected="false"
                                    >Baru selesai</button>
                                </li>
                            </ul>
                            <div class="tab-content border-0 mx-1">
                                <div class="tab-pane fade show active" id="overview-routes-active" role="tabpanel" data-route-list="active"></div>
                                <div class="tab-pane fade" id="overview-routes-completed" role="tabpanel" data-route-list="completed"></div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            {{-- Row 4 Full Width: Pemantauan Absensi Driver (Smart Switch Sedang Bertugas / Absensi Terbaru) --}}
            <div class="col-12 order-5">
                <section class="card" aria-labelledby="overview-monitor-table-title">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div class="card-title mb-0">
                            <h5 class="m-0 me-2" id="overview-monitor-table-title">Pemantauan absensi driver</h5>
                            <p class="card-subtitle mb-0" data-table-subtitle>Memuat daftar absensi...</p>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <div class="btn-group btn-group-sm" role="group" aria-label="Pilih tampilan tabel absensi">
                                <button type="button" class="btn btn-primary" data-table-mode="active" aria-pressed="true">
                                    Sedang bertugas (<span data-table-count="active">0</span>)
                                </button>
                                <button type="button" class="btn btn-label-primary" data-table-mode="recent" aria-pressed="false">
                                    Absensi terbaru (<span data-table-count="recent">0</span>)
                                </button>
                            </div>
                            <a class="btn btn-sm btn-label-secondary" href="{{ route('admin.workspace', ['role' => $role, 'section' => 'attendance']) }}">
                                Semua absensi<i class="icon-base ti tabler-chevron-right icon-16px ms-1" aria-hidden="true"></i>
                            </a>
                        </div>
                    </div>
                    <div class="card-datatable border-top">
                        <table class="dt-route-vehicles table">
                            <caption class="visually-hidden">Daftar absensi driver</caption>
                            <thead>
                                <tr>
                                    <th></th>
                                    <th>Driver &amp; kendaraan</th>
                                    <th>Absen masuk</th>
                                    <th>Absen pulang</th>
                                    <th>Status</th>
                                    <th class="w-20">Durasi kerja</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </section>
            </div>
        @else
            {{-- Fallback penuh & rapi untuk GA tanpa izin attendance.view --}}
            <div class="col-12">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <small class="text-body-secondary" data-overview-updated></small>
                    <button type="button" class="btn btn-sm btn-label-secondary" data-overview-refresh>
                        <i class="icon-base ti tabler-refresh icon-xs me-1" aria-hidden="true"></i>Perbarui
                    </button>
                </div>
            </div>
            <div class="col-lg-3 col-sm-6">
                <div class="card card-border-shadow-primary h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-2">
                            <div class="avatar me-4">
                                <span class="avatar-initial rounded bg-label-primary">
                                    <i class="icon-base ti tabler-steering-wheel icon-28px" aria-hidden="true"></i>
                                </span>
                            </div>
                            <h4 class="mb-0" data-master-kpi="active_drivers">0</h4>
                        </div>
                        <p class="mb-1">Driver aktif</p>
                        <p class="mb-0">
                            <span class="text-heading fw-medium me-2" data-master-sub="drivers_total">0 terdaftar</span>
                            <small class="text-body-secondary" data-master-note="drivers_inactive">0 nonaktif</small>
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-sm-6">
                <div class="card card-border-shadow-info h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-2">
                            <div class="avatar me-4">
                                <span class="avatar-initial rounded bg-label-info">
                                    <i class="icon-base ti tabler-users icon-28px" aria-hidden="true"></i>
                                </span>
                            </div>
                            <h4 class="mb-0" data-master-kpi="users">0</h4>
                        </div>
                        <p class="mb-1">User / Penumpang</p>
                        <p class="mb-0">
                            <span class="text-heading fw-medium me-2" data-master-sub="active_users">0 aktif</span>
                            <small class="text-body-secondary" data-master-note="users_with_driver">0 punya driver default</small>
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-sm-6">
                <div class="card card-border-shadow-warning h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-2">
                            <div class="avatar me-4">
                                <span class="avatar-initial rounded bg-label-warning">
                                    <i class="icon-base ti tabler-car icon-28px" aria-hidden="true"></i>
                                </span>
                            </div>
                            <h4 class="mb-0" data-master-kpi="vehicles">0</h4>
                        </div>
                        <p class="mb-1">Kendaraan operasional</p>
                        <p class="mb-0">
                            <span class="text-heading fw-medium me-2" data-master-sub="drivers_with_vehicle">0 default driver</span>
                            <small class="text-body-secondary">terdaftar</small>
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-sm-6">
                <div class="card card-border-shadow-success h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-2">
                            <div class="avatar me-4">
                                <span class="avatar-initial rounded bg-label-success">
                                    <i class="icon-base ti tabler-map-pin icon-28px" aria-hidden="true"></i>
                                </span>
                            </div>
                            <h4 class="mb-0" data-master-kpi="locations">0</h4>
                        </div>
                        <p class="mb-1">Lokasi geofence</p>
                        <p class="mb-0">
                            <span class="text-heading fw-medium me-2" data-master-sub="locations_split">0 AST · 0 MESS</span>
                            <small class="text-body-secondary">titik aktif</small>
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <section class="card h-100" aria-labelledby="overview-master-readiness-title">
                    <div class="card-header">
                        <h5 class="card-title mb-0" id="overview-master-readiness-title">Kesiapan data master</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table card-table table-border-top-0 table-border-bottom-0">
                                <tbody>
                                    <tr>
                                        <td class="ps-0">Driver belum memiliki kendaraan default</td>
                                        <td class="text-end pe-0 fw-medium" data-master-detail="drivers_without_vehicle">0</td>
                                    </tr>
                                    <tr>
                                        <td class="ps-0">User belum memiliki driver default</td>
                                        <td class="text-end pe-0 fw-medium" data-master-detail="users_without_default_driver">0</td>
                                    </tr>
                                    <tr>
                                        <td class="ps-0">Akun Security aktif</td>
                                        <td class="text-end pe-0 fw-medium" data-master-detail="security_accounts">0</td>
                                    </tr>
                                    <tr>
                                        <td class="ps-0">Akun Admin (IT &amp; GA) aktif</td>
                                        <td class="text-end pe-0 fw-medium" data-master-detail="admin_accounts">0</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </div>

            <div class="col-lg-6">
                <section class="card h-100" aria-labelledby="overview-master-links-title">
                    <div class="card-header">
                        <h5 class="card-title mb-0" id="overview-master-links-title">Akses cepat modul</h5>
                    </div>
                    <div class="card-body">
                        @php
                            $quickLinks = collect([
                                ['ability' => 'master.drivers.view', 'section' => 'drivers', 'label' => 'Data Driver', 'icon' => 'steering-wheel', 'tone' => 'primary'],
                                ['ability' => 'master.passengers.view', 'section' => 'users', 'label' => 'Data User / Penumpang', 'icon' => 'users', 'tone' => 'info'],
                                ['ability' => 'master.vehicles.view', 'section' => 'vehicles', 'label' => 'Data Kendaraan', 'icon' => 'car', 'tone' => 'warning'],
                                ['ability' => 'master.locations.view', 'section' => 'locations', 'label' => 'Data Lokasi Geofence', 'icon' => 'map-pin', 'tone' => 'success'],
                                ['ability' => 'reports.view', 'section' => 'reports', 'label' => 'Laporan Absensi', 'icon' => 'file-spreadsheet', 'tone' => 'primary'],
                                ['ability' => 'audit.view', 'section' => 'audit', 'label' => 'Log Audit', 'icon' => 'history', 'tone' => 'secondary'],
                            ])->filter(fn (array $item): bool => $user->can($item['ability']))->values();
                        @endphp
                        @if ($quickLinks->isNotEmpty())
                            <div class="list-group list-group-flush">
                                @foreach ($quickLinks as $item)
                                    <a class="list-group-item list-group-item-action d-flex align-items-center justify-content-between px-0" href="{{ route('admin.workspace', ['role' => $role, 'section' => $item['section']]) }}">
                                        <span class="d-flex align-items-center gap-3">
                                            <span class="avatar avatar-sm">
                                                <span class="avatar-initial rounded bg-label-{{ $item['tone'] }}">
                                                    <i class="icon-base ti tabler-{{ $item['icon'] }} icon-18px" aria-hidden="true"></i>
                                                </span>
                                            </span>
                                            <span class="fw-medium">{{ $item['label'] }}</span>
                                        </span>
                                        <i class="icon-base ti tabler-chevron-right icon-18px text-body-secondary" aria-hidden="true"></i>
                                    </a>
                                @endforeach
                            </div>
                        @else
                            <p class="text-body-secondary mb-0">Akun Anda saat ini hanya memiliki izin ringkasan dashboard.</p>
                        @endif
                    </div>
                </section>
            </div>
        @endif
    </div>
</div>
