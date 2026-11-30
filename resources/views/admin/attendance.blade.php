{{-- Vuexy app-user-list card filters and bundled DataTable. --}}
<section class="card" id="admin-attendance" data-url="{{ route('api.v1.admin.attendance.index') }}" data-detail-url="{{ route('admin.attendance.show', ['role'=>$role, 'attendance'=>'__id__']) }}" data-drivers-url="{{ route('api.v1.admin.attendance.drivers') }}" aria-busy="true">
    <div class="card-header border-bottom">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3"><h5 class="card-title mb-0">Filter</h5>@can('settings.view')<button class="btn btn-outline-secondary" type="button" data-bs-toggle="modal" data-bs-target="#admin-return-policy"><i class="icon-base ti tabler-adjustments-horizontal icon-18px me-2" aria-hidden="true"></i>Batas selisih</button>@endcan</div>
        <form id="attendance-filters" class="row pt-4 g-4 align-items-end">
            <div class="col-md-3 col-xl-2"><label class="form-label" for="attendance-from">Mulai</label><input class="form-control" id="attendance-from" name="date_from" type="date" value="{{ now('Asia/Jakarta')->startOfMonth()->toDateString() }}" required></div>
            <div class="col-md-3 col-xl-2"><label class="form-label" for="attendance-to">Sampai</label><input class="form-control" id="attendance-to" name="date_to" type="date" value="{{ now('Asia/Jakarta')->toDateString() }}" min="{{ now('Asia/Jakarta')->startOfMonth()->toDateString() }}" required></div>
            <div class="col-md-6 col-xl-4"><label class="form-label" for="attendance-driver">Driver</label><select class="select2 form-select" id="attendance-driver" name="driver_id"><option value="">Semua Driver</option></select></div>
            <div class="col-md-6 col-xl-3"><label class="form-label" for="attendance-status">Status</label><select class="form-select" id="attendance-status" name="status"><option value="">Semua status</option><option value="open">Berjalan</option><option value="completed">Selesai</option><option value="cancelled">Dibatalkan</option></select></div>
            <div class="col-md-6 col-xl-1"><button class="btn btn-label-secondary w-100" type="button" id="attendance-reset">Reset</button></div>
        </form>
        <p class="text-danger mt-3 mb-0 d-none" id="attendance-options-error" role="alert" hidden></p>
    </div>
    <div data-attendance-state="loading" class="p-6 placeholder-glow" role="status">@foreach(range(1,5) as $row)<div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>@endforeach<span class="visually-hidden">Memuat absensi…</span></div>
    <div data-attendance-state="error" class="alert alert-danger mx-6 mt-4 d-none" role="alert" hidden><p id="attendance-list-error"></p><button class="btn btn-primary" id="attendance-retry" type="button">Coba lagi</button></div>
    <div class="card-datatable"><table class="datatables-attendance table" id="attendance-table"><caption class="visually-hidden">Daftar absensi Driver</caption><thead class="border-top"><tr><th></th><th>Tanggal</th><th>Driver</th><th>Masuk</th><th>Pulang</th><th>Waktu Kerja</th><th>Selisih pulang</th><th>Status</th><th>Aksi</th></tr></thead><tbody></tbody></table></div>
</section>

@include('admin.attendance-policy')
