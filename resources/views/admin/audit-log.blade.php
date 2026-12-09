<section id="admin-audit-log" class="card" data-url="{{ route('api.v1.admin.audit.index') }}" data-detail-url="{{ route('api.v1.admin.audit.show', ['audit' => '__id__']) }}">
    <div class="card-header border-bottom">
        <form class="row g-4 align-items-end" data-audit-filters>
            <div class="col-md-4">
                <label class="form-label" for="audit-category">Kategori</label>
                <select id="audit-category" name="category" class="form-select">
                    <option value="">Semua kategori</option>
                    @foreach (\App\Models\AuditLog::CATEGORIES as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-md-3">
                <label class="form-label" for="audit-from">Tanggal mulai</label>
                <input id="audit-from" name="date_from" type="date" class="form-control">
            </div>
            <div class="col-sm-6 col-md-3">
                <label class="form-label" for="audit-to">Tanggal akhir</label>
                <input id="audit-to" name="date_to" type="date" class="form-control">
            </div>
            <div class="col-md-2">
                <button type="reset" class="btn btn-label-secondary w-100">Reset filter</button>
            </div>
        </form>
    </div>
    <div data-audit-loading class="p-6 placeholder-glow" role="status">
        @foreach (range(1, 4) as $row)
            <div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>
        @endforeach
        <span class="visually-hidden">Memuat audit log…</span>
    </div>
    <div data-audit-error class="alert alert-danger mx-6 mt-4 d-none" role="alert" hidden>
        <p data-audit-message class="mb-3"></p>
        <button type="button" class="btn btn-sm btn-label-danger" data-audit-retry>Coba lagi</button>
    </div>
    <div class="card-datatable d-none" data-audit-table hidden>
        <table id="audit-log-table" class="table align-middle">
            <caption class="visually-hidden">Daftar aktivitas audit</caption>
            <thead class="border-top"><tr><th aria-label="Rincian baris"></th><th>Waktu (WIB)</th><th>Pelaku</th><th>Tindakan</th><th>Data terkait</th><th>Aksi</th></tr></thead>
        </table>
    </div>

    <div class="modal fade" id="audit-log-detail" tabindex="-1" aria-labelledby="audit-log-detail-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="audit-log-detail-title">Detail aktivitas</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="placeholder-glow" data-audit-detail-loading role="status">
                        <div class="placeholder col-10 mb-3" aria-hidden="true"></div>
                        <div class="placeholder col-8" aria-hidden="true"></div>
                        <span class="visually-hidden">Memuat detail aktivitas…</span>
                    </div>
                    <div class="alert alert-danger d-none" data-audit-detail-error role="alert" hidden>
                        <p class="mb-2" data-audit-detail-message></p>
                        <button type="button" class="btn btn-sm btn-label-danger" data-audit-detail-retry>Coba lagi</button>
                    </div>
                    <div class="d-none" data-audit-detail-content hidden>
                        <dl class="row mb-4">
                            <dt class="col-sm-4">Tindakan</dt><dd class="col-sm-8" data-detail-field="action"></dd>
                            <dt class="col-sm-4">Pelaku</dt><dd class="col-sm-8" data-detail-field="actor"></dd>
                            <dt class="col-sm-4">Waktu</dt><dd class="col-sm-8" data-detail-field="occurred_at"></dd>
                            <dt class="col-sm-4">Data terkait</dt><dd class="col-sm-8" data-detail-field="target"></dd>
                        </dl>
                        <p class="text-body-secondary mb-0" data-audit-detail-empty>Aktivitas ini tidak memiliki rincian perubahan.</p>
                        <div class="table-responsive" data-audit-changes>
                            <table class="table table-bordered mb-0">
                                <thead><tr><th>Rincian</th><th>Sebelum</th><th>Sesudah</th></tr></thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
