{{-- Vuexy app-user-list card filters and bundled DataTable. --}}
<section class="card" id="admin-attendance" data-url="{{ route('api.v1.admin.attendance.index') }}" data-detail-url="{{ route('admin.attendance.show', ['role'=>$role, 'attendance'=>'__id__']) }}" data-state-scope="{{ auth()->id() }}" aria-busy="true">
    <div class="card-header border-bottom">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
            <h5 class="card-title mb-0">Filter absensi</h5>
            <button class="btn btn-label-secondary" type="button" id="attendance-reset">Reset filter</button>
        </div>
        <form id="attendance-filters" class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 pt-4 g-4 align-items-end">
            <div class="col">
                <label class="form-label" for="attendance-from">Tanggal mulai</label>
                <input class="form-control" id="attendance-from" name="date_from" type="date" value="{{ now('Asia/Jakarta')->startOfMonth()->toDateString() }}" required>
            </div>
            <div class="col">
                <label class="form-label" for="attendance-to">Tanggal akhir</label>
                <input class="form-control" id="attendance-to" name="date_to" type="date" value="{{ now('Asia/Jakarta')->toDateString() }}" min="{{ now('Asia/Jakarta')->startOfMonth()->toDateString() }}" required>
            </div>
            @foreach ([
                'driver' => ['Driver', 'Semua Driver', route('api.v1.admin.attendance.drivers')],
                'vehicle' => ['Kendaraan', 'Semua kendaraan', route('api.v1.admin.attendance.options', ['type' => 'vehicles'])],
                'location' => ['Lokasi absensi', 'Semua lokasi', route('api.v1.admin.attendance.options', ['type' => 'locations'])],
            ] as $filter => [$label, $placeholder, $url])
                <div class="col">
                    <label class="form-label" for="attendance-{{ $filter }}">{{ $label }}</label>
                    <select class="select2 form-select" id="attendance-{{ $filter }}" name="{{ $filter }}_id" data-options-url="{{ $url }}">
                        <option value="">{{ $placeholder }}</option>
                    </select>
                </div>
            @endforeach
            <div class="col">
                <label class="form-label" for="attendance-destination">Jalur pulang</label>
                <select class="form-select" id="attendance-destination" name="destination">
                    <option value="">Semua jalur</option><option value="AST">AST</option><option value="MESS">MESS</option>
                </select>
            </div>
            <div class="col">
                <label class="form-label" for="attendance-status">Status absensi</label>
                <select class="form-select" id="attendance-status" name="status">
                    <option value="">Semua status</option><option value="open">Belum Clock Out</option><option value="completed">Selesai</option>
                </select>
            </div>
        </form>
        <p class="text-danger mt-3 mb-0 d-none" id="attendance-options-error" role="alert" hidden></p>
    </div>
    <div data-attendance-state="loading" class="p-6 placeholder-glow" role="status">@foreach(range(1,5) as $row)<div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>@endforeach<span class="visually-hidden">Memuat absensi…</span></div>
    <div data-attendance-state="error" class="alert alert-danger mx-6 mt-4 d-none" role="alert" hidden><p class="mb-3" id="attendance-list-error"></p><button class="btn btn-sm btn-label-danger" id="attendance-retry" type="button">Coba lagi</button></div>
    <div class="card-datatable">
        <table class="datatables-attendance table table-sm align-middle" id="attendance-table">
            <caption class="caption-top px-4 pt-0">Jam masuk dan pulang yang diakui (WIB)</caption>
            <thead class="border-top">
                <tr>
                    <th class="px-2"></th>
                    <th class="ps-2">Tanggal</th>
                    <th class="ps-2">Driver</th>
                    <th class="ps-2">Kendaraan / Jalur</th>
                    <th class="ps-2">Clock In</th>
                    <th class="ps-2">Clock Out</th>
                    <th class="ps-2">Waktu kerja</th>
                    <th class="ps-2">Status</th>
                    <th class="px-2">Aksi</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</section>
