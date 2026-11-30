{{-- Vuexy profile Activity Timeline, native cards, and basic tables. --}}
<section id="admin-attendance-detail" data-url="{{ route('api.v1.admin.attendance.show', ['attendance'=>$attendanceDetailId]) }}" aria-busy="true">
    <div class="d-flex justify-content-between flex-wrap gap-3 mb-6">
        <a class="btn btn-outline-primary" href="{{ route('admin.workspace', ['role'=>$role,'section'=>'attendance']) }}"><i class="icon-base ti tabler-arrow-left icon-18px me-2" aria-hidden="true"></i>Kembali</a>
        <div class="d-flex gap-3">@can('settings.view')<button class="btn btn-outline-secondary" type="button" data-bs-toggle="modal" data-bs-target="#admin-return-policy">Batas selisih</button>@endcan
        <button class="btn btn-label-secondary" type="button" id="attendance-detail-refresh"><i class="icon-base ti tabler-refresh icon-18px me-2" aria-hidden="true"></i>Perbarui</button></div>
    </div>
    <div data-detail-state="loading" class="card p-6 placeholder-glow" role="status">@foreach(range(1,5) as $row)<div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>@endforeach<span class="visually-hidden">Memuat detail absensi…</span></div>
    <div data-detail-state="error" class="alert alert-danger d-none" role="alert" hidden><p id="attendance-detail-error"></p><button class="btn btn-primary" id="attendance-detail-retry" type="button">Coba lagi</button></div>
    <div data-detail-state="ready" class="d-none" hidden>
        <div class="card mb-6"><div class="card-body d-flex align-items-center justify-content-between flex-wrap gap-4">
            <div><h5 class="mb-1" id="attendance-detail-driver"></h5><span class="text-body-secondary" id="attendance-detail-date"></span></div>
            <div class="d-flex align-items-center flex-wrap gap-4"><span id="attendance-detail-status"></span><div><small class="text-body-secondary d-block">Waktu Kerja</small><span class="h5 mb-0" id="attendance-detail-duration"></span></div></div>
        </div></div>
        <div class="card mb-6"><h5 class="card-header">Waktu absensi</h5><div class="table-responsive"><table class="table mb-0"><caption class="visually-hidden">Perbandingan waktu asli, dihitung, dan diakui</caption><thead class="border-top"><tr><th></th><th>Tercatat</th><th>Dihitung</th><th>Diakui</th></tr></thead><tbody id="attendance-detail-times"></tbody></table></div></div>
        <div class="card mb-6"><div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-3"><h5 class="mb-0">Perjalanan pulang</h5><div id="attendance-comparison-status"></div></div><div class="card-body pt-0" id="attendance-return-comparison"></div></div>
        <div class="row g-6">
            <div class="col-xl-8"><div class="card card-action mb-6">
                <div class="card-header align-items-center"><h5 class="card-action-title mb-0"><i class="icon-base ti tabler-history icon-lg me-4" aria-hidden="true"></i>Timeline</h5></div>
                <div class="card-body pt-3"><ul class="timeline mb-0" id="attendance-detail-timeline"></ul><p class="text-body-secondary mb-0 d-none" id="attendance-timeline-empty" hidden>Belum ada kejadian tercatat.</p></div>
            </div></div>
            <div class="col-xl-4">
                <div class="card mb-6"><h5 class="card-header">Pengantaran</h5><div class="card-body" id="attendance-detail-services"></div></div>
                <div class="card mb-6"><h5 class="card-header">Catatan Driver</h5><div class="card-body" id="attendance-detail-notes"></div></div>
            </div>
        </div>
        <div class="card"><h5 class="card-header">Riwayat koreksi</h5><div class="card-body pt-0" id="attendance-detail-revisions"></div></div>
    </div>
</section>

@include('admin.attendance-policy')
