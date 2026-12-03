{{-- Vuexy profile Activity Timeline, native cards, and basic tables. --}}
<section id="admin-attendance-detail" data-url="{{ route('api.v1.admin.attendance.show', ['attendance'=>$attendanceDetailId]) }}" data-review-url="{{ route('api.v1.admin.attendance.reviews.store', ['attendance'=>$attendanceDetailId]) }}" data-correction-url="{{ route('api.v1.admin.attendance.corrections.store', ['attendance'=>$attendanceDetailId]) }}" data-early-url="{{ route('api.v1.admin.attendance.early-review.store', ['attendance'=>$attendanceDetailId]) }}" data-boarding-exception-url="{{ route('api.v1.admin.attendance.boarding-exception.store', ['attendance'=>$attendanceDetailId]) }}" aria-busy="true">
    <div class="d-flex justify-content-between flex-wrap gap-3 mb-6">
        <a class="btn btn-outline-primary" href="{{ route('admin.workspace', ['role'=>$role,'section'=>'attendance']) }}"><i class="icon-base ti tabler-arrow-left icon-18px me-2" aria-hidden="true"></i>Kembali</a>
        <button class="btn btn-label-secondary" type="button" id="attendance-detail-refresh"><i class="icon-base ti tabler-refresh icon-18px me-2" aria-hidden="true"></i>Perbarui</button>
    </div>
    <div id="attendance-review-success" class="alert alert-success d-none" role="status" hidden></div>
    <div data-detail-state="loading" class="card p-6 placeholder-glow" role="status">@foreach(range(1,5) as $row)<div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>@endforeach<span class="visually-hidden">Memuat detail absensi…</span></div>
    <div data-detail-state="error" class="alert alert-danger d-none" role="alert" hidden><p id="attendance-detail-error"></p><button class="btn btn-primary" id="attendance-detail-retry" type="button">Coba lagi</button></div>
    <div data-detail-state="ready" class="d-none" hidden>
        <div class="card mb-6">
            <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-4">
                <div>
                    <div class="d-flex align-items-center gap-3 flex-wrap mb-1"><h5 class="mb-0" id="attendance-detail-driver"></h5><span id="attendance-detail-status"></span></div>
                    <span class="text-body-secondary" id="attendance-detail-date"></span>
                </div>
                @can('attendance.edit')
                    <button class="btn btn-outline-primary d-none" type="button" id="attendance-correct" hidden><i class="icon-base ti tabler-edit icon-18px me-2" aria-hidden="true"></i>Koreksi absensi</button>
                @endcan
            </div>
            <div class="card-body pt-0">
                <dl class="row g-4 mb-0">
                    <div class="col-6 col-sm-4"><dt class="text-body-secondary fw-normal">Masuk (WIB)</dt><dd class="h5 mt-1 mb-0" id="attendance-detail-start"></dd></div>
                    <div class="col-6 col-sm-4"><dt class="text-body-secondary fw-normal">Pulang (WIB)</dt><dd class="h5 mt-1 mb-0" id="attendance-detail-end"></dd></div>
                    <div class="col-12 col-sm-4"><dt class="text-body-secondary fw-normal">Waktu kerja</dt><dd class="h5 mt-1 mb-0" id="attendance-detail-duration"></dd></div>
                </dl>
                <div class="mt-4 d-none" id="attendance-time-breakdown" hidden>
                    <button class="btn btn-sm btn-label-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#attendance-time-comparison" aria-controls="attendance-time-comparison" aria-expanded="false">Rincian perhitungan<i class="icon-base ti tabler-chevron-down icon-16px ms-1" aria-hidden="true"></i></button>
                    <div class="collapse" id="attendance-time-comparison">
                        <div class="table-responsive mt-4">
                            <table class="table table-sm mb-0">
                                <caption class="visually-hidden">Perbandingan waktu tercatat, dihitung, dan diakui</caption>
                                <thead class="border-top"><tr><th scope="col">Absensi (WIB)</th><th scope="col">Tercatat</th><th scope="col">Dihitung sistem</th><th scope="col">Diakui</th></tr></thead>
                                <tbody id="attendance-detail-times"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="card mb-6 d-none" id="attendance-early-card" hidden>
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-3"><h5 class="mb-0">Absen lebih awal</h5><span id="attendance-early-status"></span></div>
            <div class="card-body pt-0" id="attendance-early-content"></div>
            @can('attendance.review')<div class="card-body pt-0 d-flex flex-wrap gap-3 d-none" id="attendance-early-actions" hidden>
                <button class="btn btn-primary" type="button" data-early-decision="approved"><i class="icon-base ti tabler-check icon-18px me-2" aria-hidden="true"></i>Setujui</button>
                <button class="btn btn-outline-danger" type="button" data-early-decision="rejected">Tolak</button>
            </div>@endcan
        </div>
        <div class="row g-6 mb-6 align-items-start">
            <div class="col-xl-7">
                <div class="card card-action">
                    <div class="card-header align-items-center"><h5 class="card-action-title mb-0"><i class="icon-base ti tabler-history icon-lg me-4" aria-hidden="true"></i>Riwayat aktivitas</h5></div>
                    <div class="card-body pt-3"><ol class="timeline mb-0" id="attendance-detail-timeline"></ol><p class="text-body-secondary mb-0 d-none" id="attendance-timeline-empty" hidden>Belum ada aktivitas tercatat.</p></div>
                </div>
            </div>
            <div class="col-xl-5 d-grid gap-6">
                <div class="card d-none" id="attendance-return-card" hidden>
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-3"><h5 class="mb-0">Pemeriksaan pulang</h5><div id="attendance-comparison-status"></div></div>
                    <div class="card-body pt-0" id="attendance-return-comparison"></div>
                    @can('attendance.review')
                        <div class="card-body pt-0 d-flex gap-3 flex-wrap d-none" id="attendance-review-actions" hidden>
                            <button class="btn btn-primary d-none" type="button" id="attendance-accept" hidden><i class="icon-base ti tabler-check icon-18px me-2" aria-hidden="true"></i>Tandai wajar</button>
                            <button class="btn btn-outline-secondary d-none" type="button" id="attendance-reopen" hidden>Buka pemeriksaan</button>
                        </div>
                    @endcan
                </div>
                <div class="card d-none" id="attendance-services-card" hidden><h5 class="card-header">Pengantaran</h5><div class="card-body pt-0" id="attendance-detail-services"></div></div>
                <div class="card d-none" id="attendance-notes-card" hidden><h5 class="card-header">Catatan Driver</h5><div class="card-body pt-0" id="attendance-detail-notes"></div></div>
            </div>
        </div>
        <div class="card mb-6 d-none" id="attendance-reviews-card" hidden><h5 class="card-header">Riwayat pemeriksaan selisih</h5><div class="card-body pt-0" id="attendance-detail-reviews"></div></div>
        <div class="card d-none" id="attendance-revisions-card" hidden><h5 class="card-header">Riwayat koreksi</h5><div class="card-body pt-0" id="attendance-detail-revisions"></div></div>
    </div>
</section>

@can('attendance.edit')
<x-admin.modal id="admin-attendance-correction" title="Koreksi absensi">
    <form id="attendance-correction-form">
        <div class="mb-4"><label class="form-label" for="attendance-correction-start">Masuk (WIB)</label><input class="form-control" type="datetime-local" id="attendance-correction-start" step="1" required></div>
        <div class="mb-4"><label class="form-label" for="attendance-correction-end">Pulang (WIB)</label><input class="form-control" type="datetime-local" id="attendance-correction-end" step="1" required></div>
        <div class="mb-4"><label class="form-label" for="attendance-correction-notes">Catatan <span class="text-body-secondary">(opsional)</span></label><textarea class="form-control" id="attendance-correction-notes" maxlength="1000" rows="3"></textarea></div>
        <div class="d-flex justify-content-between gap-3 border-top pt-4"><span class="text-body-secondary">Waktu Kerja</span><span class="fw-medium" id="attendance-correction-duration" aria-live="polite">—</span></div>
        <div class="alert alert-danger mt-4 mb-0 d-none" id="attendance-correction-error" role="alert" hidden></div>
        <button class="btn btn-outline-secondary mt-4 d-none" type="button" id="attendance-correction-reload" hidden>Muat ulang</button>
    </form>
    <x-slot:footer><button class="btn btn-label-secondary" type="button" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit" form="attendance-correction-form" id="attendance-correction-save">Simpan koreksi</button></x-slot:footer>
</x-admin.modal>
@endcan
@can('attendance.review')
<x-admin.modal id="admin-early-review" title="Verifikasi absen lebih awal">
    <form id="early-review-form">
        <p class="text-body-secondary" id="early-review-description"></p>
        <div class="mb-4"><label class="form-label" for="early-review-notes">Catatan <span class="text-body-secondary">(opsional)</span></label><textarea class="form-control" id="early-review-notes" maxlength="1000" rows="3"></textarea></div>
        <div class="alert alert-danger d-none" id="early-review-error" role="alert" hidden></div>
        <button class="btn btn-outline-secondary d-none" type="button" id="early-review-reload" hidden>Muat ulang</button>
    </form>
    <x-slot:footer><button class="btn btn-label-secondary" type="button" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit" form="early-review-form" id="early-review-save">Simpan</button></x-slot:footer>
</x-admin.modal>
<x-admin.modal id="admin-attendance-review" title="Tandai wajar">
    <form id="attendance-review-form">
        <p class="text-body-secondary" id="attendance-review-description">Jam absensi tetap.</p>
        <div class="mb-4"><label class="form-label" for="attendance-review-notes"><span id="attendance-review-note-label">Catatan</span> <span class="text-body-secondary" id="attendance-review-note-optional">(opsional)</span></label><textarea class="form-control" id="attendance-review-notes" maxlength="1000" rows="3"></textarea></div>
        <div class="alert alert-danger d-none" id="attendance-review-error" role="alert" hidden></div>
        <button class="btn btn-outline-secondary d-none" type="button" id="attendance-review-reload" hidden>Muat ulang</button>
    </form>
    <x-slot:footer><button class="btn btn-label-secondary" type="button" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit" form="attendance-review-form" id="attendance-review-save">Tandai wajar</button></x-slot:footer>
</x-admin.modal>
@endcan
