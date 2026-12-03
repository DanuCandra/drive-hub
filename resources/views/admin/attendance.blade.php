{{-- Vuexy app-user-list card filters and bundled DataTable. --}}
<section class="card" id="admin-attendance" data-url="{{ route('api.v1.admin.attendance.index') }}" data-detail-url="{{ route('admin.attendance.show', ['role'=>$role, 'attendance'=>'__id__']) }}" data-drivers-url="{{ route('api.v1.admin.attendance.drivers') }}" data-state-scope="{{ auth()->id() }}" aria-busy="true">
    <div class="card-header border-bottom">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
            <h5 class="card-title mb-0">Filter absensi</h5>
            <button class="btn btn-label-secondary" type="button" id="attendance-reset">Reset filter</button>
        </div>
        <form id="attendance-filters" class="row pt-4 g-4 align-items-end">
            <div class="col-sm-6 col-lg-4 col-xl-2"><label class="form-label" for="attendance-from">Tanggal mulai</label><input class="form-control" id="attendance-from" name="date_from" type="date" value="{{ now('Asia/Jakarta')->startOfMonth()->toDateString() }}" required></div>
            <div class="col-sm-6 col-lg-4 col-xl-2"><label class="form-label" for="attendance-to">Tanggal akhir</label><input class="form-control" id="attendance-to" name="date_to" type="date" value="{{ now('Asia/Jakarta')->toDateString() }}" min="{{ now('Asia/Jakarta')->startOfMonth()->toDateString() }}" required></div>
            <div class="col-sm-12 col-lg-4 col-xl-3"><label class="form-label" for="attendance-driver">Driver</label><select class="select2 form-select" id="attendance-driver" name="driver_id"><option value="">Semua Driver</option></select></div>
            <div class="col-sm-6 col-xl-2"><label class="form-label" for="attendance-status">Status absensi</label><select class="form-select" id="attendance-status" name="status"><option value="">Semua status</option><option value="open">Berjalan</option><option value="completed">Selesai</option><option value="cancelled">Dibatalkan</option></select></div>
            <div class="col-sm-6 col-xl-3"><label class="form-label" for="attendance-early-status">Absen lebih awal</label><select class="form-select" id="attendance-early-status" name="early_status"><option value="">Semua pengajuan</option><option value="pending">Menunggu verifikasi</option><option value="approved">Disetujui</option><option value="rejected">Ditolak</option></select></div>
        </form>
        <p class="text-danger mt-3 mb-0 d-none" id="attendance-options-error" role="alert" hidden></p>
    </div>
    <div data-attendance-state="loading" class="p-6 placeholder-glow" role="status">@foreach(range(1,5) as $row)<div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>@endforeach<span class="visually-hidden">Memuat absensi…</span></div>
    <div data-attendance-state="error" class="alert alert-danger mx-6 mt-4 d-none" role="alert" hidden><p id="attendance-list-error"></p><button class="btn btn-primary" id="attendance-retry" type="button">Coba lagi</button></div>
    <div class="card-datatable">
        <table class="datatables-attendance table table-sm align-middle" id="attendance-table">
            <caption class="caption-top px-4 pt-0">Jam masuk dan pulang yang diakui (WIB)</caption>
            <thead class="border-top">
                <tr>
                    <th class="px-2"></th>
                    <th class="ps-2">Tanggal</th>
                    <th class="ps-2">Driver</th>
                    <th class="ps-2">Masuk</th>
                    <th class="ps-2">Pulang</th>
                    <th class="ps-2">Waktu kerja</th>
                    <th class="px-2">Pemeriksaan pulang</th>
                    <th class="ps-2">Status</th>
                    <th class="px-2">Aksi</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</section>
