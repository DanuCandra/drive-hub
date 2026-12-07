{{-- Vuexy dashboards-analytics: Website Analytics, Average Daily Sales, Sales Overview, Earning Reports, and Support Tracker. --}}
@php
    $hasAttendance = auth()->user()->can('attendance.view');
    $metrics = $hasAttendance
        ? [['active_drivers' => 'Driver aktif', 'open_sessions' => 'Sesi terbuka'], ['vehicles' => 'Kendaraan', 'previous_days' => 'Lintas hari']]
        : [['active_drivers' => 'Driver aktif', 'users' => 'User'], ['vehicles' => 'Kendaraan', 'locations' => 'Lokasi']];
@endphp
<div id="admin-summary" data-url="{{ route('api.v1.admin.overview') }}" aria-busy="true"
    @if ($hasAttendance) data-summary-operations @endif
>
    <div data-summary-state="loading" class="row g-6 placeholder-glow" role="status">
        <span class="visually-hidden">Memuat dashboard</span>
        @foreach ($hasAttendance ? ['col-xl-6', 'col-xl-3 col-sm-6', 'col-xl-3 col-sm-6', 'col-lg-6', 'col-lg-6'] : ['col-xl-6'] as $width)
            <div class="{{ $width }}"><div class="card h-100"><div class="card-body"><span class="placeholder col-12 py-12" aria-hidden="true"></span></div></div></div>
        @endforeach
    </div>
    <div data-summary-state="error" class="alert alert-danger d-none" role="alert" hidden>
        <p class="mb-3" data-summary-error></p>
        <button class="btn btn-sm btn-label-danger" type="button" data-summary-retry>Coba lagi</button>
    </div>
    <div data-summary-state="ready" class="row g-6 d-none" hidden>
        <div class="col-xl-6 col-12">
            <section class="swiper-container swiper-container-horizontal swiper swiper-card-advance-bg h-100" aria-labelledby="overview-operational-title">
                <div class="swiper-wrapper">
                    <div class="swiper-slide">
                        <div class="row">
                            <div class="col-12">
                                <h2 id="overview-operational-title" class="h5 text-white mb-0">{{ $hasAttendance ? 'Absensi Driver' : 'Data operasional' }}</h2>
                            </div>
                            <div class="col-lg-8 col-md-9 col-12 pt-4 pt-md-9 text-white">
                                <div class="row">
                                    @foreach ($metrics as $column)
                                        <div class="col-6">
                                            <ul class="list-unstyled mb-0">
                                                @foreach ($column as $key => $label)
                                                    <li class="d-flex mb-4 align-items-center">
                                                        <span class="fw-medium me-2 website-analytics-text-bg" data-summary-value="{{ $key }}"></span>
                                                        <span class="text-wrap">{{ $label }}</span>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            <div class="col-lg-4 col-md-3 my-md-0 d-none d-md-block" aria-hidden="true">
                                <img data-overview-illustration alt="" width="120" height="120" class="card-website-analytics-img">
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        @if ($hasAttendance)
            <div class="col-xl-3 col-sm-6">
                <section class="card h-100" aria-labelledby="overview-hours-title">
                    <div class="card-header pb-0">
                        <h2 id="overview-hours-title" class="h5 card-title mb-3">Total jam kerja</h2>
                        <p class="mb-1 text-body-secondary">7 hari terakhir</p>
                        <p class="mb-0"><strong class="h4 mb-0 text-nowrap"><span data-summary-value="work_hours"></span> <small class="fs-6">jam</small></strong> <strong class="h5 mb-0 text-nowrap"><span data-summary-value="work_remainder"></span> <small class="fs-6">menit</small></strong></p>
                    </div>
                    <div class="card-body px-0">
                        <div id="averageDailySales" aria-hidden="true"></div>
                        <ul data-hours-values class="visually-hidden" aria-label="Jam kerja per tanggal"></ul>
                        <p data-hours-empty class="text-body-secondary small mx-6 mt-4 mb-0 d-none" hidden>Belum ada jam kerja tercatat.</p>
                    </div>
                </section>
            </div>
            <div class="col-xl-3 col-sm-6">
                <section class="card h-100" aria-labelledby="overview-today-title">
                    <div class="card-header pb-4">
                        <h2 id="overview-today-title" class="h5 card-title mb-1">Sesi hari ini</h2>
                        <p class="h4 mb-0" data-summary-value="started_today"></p>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-end gap-2">
                            <div>
                                <div class="d-flex align-items-center gap-2 mb-2"><span class="badge bg-label-info p-1 rounded"><i class="icon-base ti tabler-circle-check icon-sm" aria-hidden="true"></i></span><span class="small">Selesai</span></div>
                                <p class="h5 mb-0" data-summary-value="completed_today"></p>
                            </div>
                            <div class="text-end">
                                <div class="d-flex justify-content-end align-items-center gap-2 mb-2"><span class="small">Terbuka</span><span class="badge bg-label-primary p-1 rounded"><i class="icon-base ti tabler-clock icon-sm" aria-hidden="true"></i></span></div>
                                <p class="h5 mb-0" data-summary-value="open_today"></p>
                            </div>
                        </div>
                        <div class="progress mt-4" style="height: 10px" data-today-progress hidden role="progressbar" aria-label="Persentase sesi hari ini yang selesai" aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar bg-info" data-completed-segment></div>
                            <div class="progress-bar bg-primary flex-grow-1"></div>
                        </div>
                    </div>
                </section>
            </div>

            <div class="col-lg-6">
                <section class="card h-100" aria-labelledby="overview-trend-title">
                    <div class="card-header pb-0 d-flex justify-content-between">
                        <div class="card-title mb-0">
                            <h2 class="h5 mb-1" id="overview-trend-title">Tren absensi</h2>
                            <p class="card-subtitle mb-0" data-overview-dates></p>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row align-items-center g-4 mt-2">
                            <div class="col-md-4">
                                <p class="h2 mb-1" data-summary-value="started_week"></p>
                                <small class="text-body-secondary">Sesi dimulai</small>
                            </div>
                            <div class="col-md-8"><div id="weeklyEarningReports" aria-hidden="true"></div></div>
                        </div>
                        <ul data-trend-values class="visually-hidden" aria-label="Jumlah sesi per tanggal kerja"></ul>
                        <p data-trend-empty class="text-body-secondary my-4 d-none" hidden>Belum ada absensi dalam periode ini.</p>
                        <div class="border rounded p-4 mt-4" data-trend-breakdown hidden>
                            <div class="row">
                                <div class="col-6">
                                    <span class="badge rounded bg-label-info p-1 me-1"><i class="icon-base ti tabler-circle-check icon-sm" aria-hidden="true"></i></span><span class="small">Selesai</span>
                                    <p class="h5 mt-2 mb-0" data-summary-value="completed_week"></p>
                                </div>
                                <div class="col-6">
                                    <span class="badge rounded bg-label-primary p-1 me-1"><i class="icon-base ti tabler-clock icon-sm" aria-hidden="true"></i></span><span class="small">Masih terbuka</span>
                                    <p class="h5 mt-2 mb-0" data-summary-value="open_week"></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
            <div class="col-lg-6">
                <section class="card h-100" aria-labelledby="overview-sessions-title">
                    <div class="card-header d-flex justify-content-between flex-wrap gap-3">
                        <div class="card-title mb-0">
                            <h2 class="h5 mb-1" id="overview-sessions-title">Status sesi terbuka</h2>
                            <p class="card-subtitle mb-0 d-none" data-overview-previous hidden></p>
                        </div>
                        @can('services.view')
                            <a class="btn btn-sm btn-label-primary align-self-start" href="{{ route('admin.workspace', ['role' => $role, 'section' => 'services']) }}">Lihat sesi<i class="icon-base ti tabler-chevron-right icon-16px ms-1" aria-hidden="true"></i></a>
                        @endcan
                    </div>
                    <div class="card-body row align-items-center g-4">
                        <div class="col-12 col-sm-6 col-xxl-5">
                            <ul class="p-0 m-0 list-unstyled">
                                @foreach ([
                                    'working' => ['Sedang bekerja', 'steering-wheel', 'primary'],
                                    'waiting_user' => ['Menunggu User', 'user-check', 'info'],
                                    'waiting_security' => ['Menunggu Security', 'shield-check', 'warning'],
                                ] as $key => [$label, $icon, $tone])
                                    <li class="d-flex gap-3 align-items-center mb-3">
                                        <div class="badge rounded bg-label-{{ $tone }} p-1_5"><i class="icon-base ti tabler-{{ $icon }} icon-md" aria-hidden="true"></i></div>
                                        <div><p class="mb-0 fw-medium">{{ $label }}</p><small class="text-body-secondary" data-summary-value="{{ $key }}"></small></div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                        <div class="col-12 col-sm-6 col-xxl-7">
                            <div id="supportTracker" aria-hidden="true"></div>
                            <p data-session-ratio class="visually-hidden"></p>
                            <div data-session-empty class="text-center py-4 d-none" hidden>
                                <div class="avatar avatar-lg mx-auto mb-3"><span class="avatar-initial rounded bg-label-success"><i class="icon-base ti tabler-circle-check icon-32px" aria-hidden="true"></i></span></div>
                                <p class="text-body-secondary small mb-0">Belum ada sesi terbuka.</p>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        @endif
    </div>
</div>
