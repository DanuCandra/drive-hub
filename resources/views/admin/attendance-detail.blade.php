<section id="admin-attendance-detail" data-url="{{ route('api.v1.admin.attendance.show', ['attendance' => $attendanceDetailId]) }}" data-correction-url="{{ route('api.v1.admin.attendance.corrections.store', ['attendance' => $attendanceDetailId]) }}" aria-busy="true">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-6">
        <a href="{{ route('admin.workspace', ['role' => $role, 'section' => request()->query('from') === 'services' && auth()->user()->can('services.view') ? 'services' : 'attendance']) }}" class="btn btn-outline-primary"><i class="icon-base ti tabler-arrow-left icon-18px me-2" aria-hidden="true"></i>Kembali</a>
        <button class="btn btn-label-secondary" type="button" id="attendance-detail-refresh"><i class="icon-base ti tabler-refresh icon-18px me-2" aria-hidden="true"></i>Perbarui</button>
    </div>
    <div data-detail-state="loading" class="card p-6 placeholder-glow" role="status">
        @foreach (range(1, 3) as $row)<div class="placeholder col-6 mb-4 py-3" aria-hidden="true"></div>@endforeach
        <span class="visually-hidden">Memuat absensi</span>
    </div>
    <div data-detail-state="error" class="alert alert-danger d-none" role="alert" hidden>
        <p id="attendance-detail-error" class="mb-3"></p>
        <button class="btn btn-sm btn-label-danger" type="button" id="attendance-detail-retry">Coba lagi</button>
    </div>
    <div data-detail-state="ready" class="d-none" hidden>
        <div class="card mb-6">
            <div class="card-header border-bottom d-flex align-items-start justify-content-between flex-wrap gap-4">
                <div>
                    <h2 class="card-title h5 mb-1" data-driver-name></h2>
                    <p class="mb-0 text-body-secondary" data-driver-date></p>
                </div>
                <span class="badge" data-attendance-status></span>
            </div>
            <div class="card-body pt-6">
                <dl class="row g-4 mb-0">
                    <div class="col-sm-4">
                        <dt class="text-body-secondary fw-normal mb-1">Clock In</dt>
                        <dd class="h6 mb-0" data-clock-in></dd>
                        <p class="small text-body-secondary mb-0 d-none" data-clock-in-location hidden></p>
                        <small class="text-body-secondary d-none" data-original-in hidden></small>
                    </div>
                    <div class="col-sm-4">
                        <dt class="text-body-secondary fw-normal mb-1">Clock Out</dt>
                        <dd class="h6 mb-0" data-clock-out></dd>
                        <p class="small text-body-secondary mb-0 d-none" data-clock-out-location hidden></p>
                        <small class="text-body-secondary d-none" data-original-out hidden></small>
                    </div>
                    <div class="col-sm-4"><dt class="text-body-secondary fw-normal mb-1">Waktu kerja</dt><dd class="h6 mb-0" data-work-duration></dd></div>
                </dl>
            </div>
            @can('attendance.edit')
                <div class="card-footer border-top pt-5 d-none" data-attendance-correct-footer hidden>
                    <button class="btn btn-primary d-none" type="button" id="attendance-correct" hidden><i class="icon-base ti tabler-pencil icon-xs me-2" aria-hidden="true"></i>Koreksi jam</button>
                </div>
            @endcan
        </div>
        <div class="row g-6 align-items-stretch">
            <div class="col-12 col-xl-5">
                <section class="card h-100" aria-labelledby="attendance-timeline-title">
                    <div class="card-header"><h2 id="attendance-timeline-title" class="card-title h5 mb-0">Riwayat aktivitas</h2></div>
                    <div class="card-body pt-0">
                        <p class="text-body-secondary mb-0" data-timeline-empty>Belum ada aktivitas yang tercatat.</p>
                        <ol class="timeline mb-0" data-attendance-timeline></ol>
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-7">
                <x-admin.attendance-map heading-id="attendance-map-title" title="Peta absensi" class="h-100" />
            </div>
        </div>
    </div>
</section>

@can('attendance.edit')
    <x-admin.modal id="admin-attendance-correction" title="Koreksi jam absensi">
        <form id="attendance-correction-form">
            <div class="mb-4"><label class="form-label" for="attendance-correction-start">Clock In (WIB)</label><input class="form-control" type="datetime-local" id="attendance-correction-start" step="1" required></div>
            <div class="mb-4">
                <label class="form-label" for="attendance-correction-end">Clock Out (WIB)</label>
                <input class="form-control" type="datetime-local" id="attendance-correction-end" step="1" aria-describedby="attendance-correction-end-hint">
                <div id="attendance-correction-end-hint" class="form-text">Isi untuk menutup sesi.</div>
            </div>
            <div class="mb-4"><label class="form-label" for="attendance-correction-reason">Alasan koreksi</label><textarea class="form-control" id="attendance-correction-reason" maxlength="1000" rows="3" required></textarea></div>
            <div class="d-flex justify-content-between gap-3 border-top pt-4"><span class="text-body-secondary">Waktu kerja</span><span class="fw-medium" id="attendance-correction-duration" aria-live="polite">—</span></div>
            <button class="btn btn-outline-secondary mt-4 d-none" type="button" id="attendance-correction-reload" hidden>Muat ulang</button>
        </form>
        <x-slot:footer>
            <button class="btn btn-label-secondary" type="button" data-bs-dismiss="modal">Batal</button>
            <button class="btn btn-primary" type="submit" form="attendance-correction-form" id="attendance-correction-save">Simpan koreksi</button>
        </x-slot:footer>
    </x-admin.modal>
@endcan
