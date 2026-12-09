<section id="active-work-sessions"
    data-url="{{ route('api.v1.admin.services.index') }}"
    @can('attendance.view')
        data-detail-url="{{ route('admin.attendance.show', ['role' => $role, 'attendance' => '__id__', 'from' => 'services']) }}"
    @endcan
    aria-busy="true"
    aria-label="Pemantauan sesi aktif"
>
    <div class="row g-6 mb-6">
        @foreach ([
            'working' => ['Sedang bekerja', 'success', 'steering-wheel'],
            'waiting' => ['Menunggu Clock Out', 'warning', 'clock'],
            'review' => ['Sesi hari sebelumnya', 'danger', 'calendar-exclamation'],
        ] as $key => [$label, $color, $icon])
            <div class="col-sm-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-start justify-content-between gap-2">
                            <div class="content-left">
                                <span class="text-heading">{{ $label }}</span>
                                <div class="d-flex align-items-center my-1">
                                    <p class="h4 mb-0" data-session-count="{{ $key }}">—</p>
                                </div>
                            </div>
                            <div class="avatar">
                                <span class="avatar-initial rounded bg-label-{{ $color }}">
                                    <i class="icon-base ti tabler-{{ $icon }} icon-26px" aria-hidden="true"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header border-bottom">
            <div class="row g-4 align-items-end justify-content-between">
                <div class="col-sm-6 col-md-4">
                    <label class="form-label" for="active-session-filter">Status sesi</label>
                    <select class="form-select" id="active-session-filter" data-session-filter>
                        <option value="">Semua sesi aktif</option>
                        <option value="working">Sedang bekerja</option>
                        <option value="waiting">Menunggu Clock Out</option>
                        <option value="review">Sesi hari sebelumnya</option>
                    </select>
                </div>
                <div class="col-sm-auto d-flex flex-wrap gap-3 align-items-center">
                    <small class="text-body-secondary" data-session-updated></small>
                    <button class="btn btn-label-secondary" type="button" data-session-refresh>
                        <i class="icon-base ti tabler-refresh icon-xs me-2" aria-hidden="true"></i>Perbarui
                    </button>
                </div>
            </div>
        </div>
        <div class="p-6 placeholder-glow" data-session-loading role="status">
            <span class="visually-hidden">Memuat sesi aktif</span>
            @foreach (range(1, 4) as $row)
                <div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>
            @endforeach
        </div>
        <div class="alert alert-danger mx-6 mt-4 d-none" data-session-error role="alert" hidden>
            <p class="mb-3" data-session-error-message></p>
            <button class="btn btn-sm btn-label-danger" type="button" data-session-refresh>Coba lagi</button>
        </div>
        <div class="card-datatable d-none" data-session-table hidden>
            <table class="table table-sm align-middle">
                <caption class="visually-hidden">Sesi kerja Driver yang masih terbuka</caption>
                <thead class="border-top">
                    <tr>
                        <th></th><th>Driver</th><th>Tanggal kerja</th><th>Clock In (WIB)</th>
                        <th>Kendaraan</th><th>Clock Out oleh</th><th>Status</th>
                        @can('attendance.view')<th>Aksi</th>@endcan
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</section>
