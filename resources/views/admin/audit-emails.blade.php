<section id="admin-audit-emails" data-url="{{ route('api.v1.admin.audit.emails') }}">
    <div class="card mb-6">
        <div class="card-widget-separator-wrapper">
            <div class="card-body card-widget-separator">
                <div class="row gy-4 gy-sm-1">
                    <div class="col-sm-6 col-lg-3">
                        <div class="d-flex justify-content-between align-items-start card-widget-1 border-end pb-4 pb-sm-0">
                            <div>
                                <h4 class="mb-0" data-email-metric="total">—</h4>
                                <p class="mb-0 text-body-secondary">Total pengiriman</p>
                            </div>
                            <span class="avatar me-sm-6">
                                <span class="avatar-initial rounded bg-label-primary">
                                    <i class="icon-base ti tabler-mail icon-26px" aria-hidden="true"></i>
                                </span>
                            </span>
                        </div>
                        <hr class="d-none d-sm-block d-lg-none me-6">
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="d-flex justify-content-between align-items-start card-widget-2 border-end pb-4 pb-sm-0">
                            <div>
                                <h4 class="mb-0" data-email-metric="sent">—</h4>
                                <p class="mb-0 text-body-secondary">Terkirim</p>
                            </div>
                            <span class="avatar me-lg-6">
                                <span class="avatar-initial rounded bg-label-success">
                                    <i class="icon-base ti tabler-mail-check icon-26px" aria-hidden="true"></i>
                                </span>
                            </span>
                        </div>
                        <hr class="d-none d-sm-block d-lg-none">
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="d-flex justify-content-between align-items-start border-end pb-4 pb-sm-0 card-widget-3">
                            <div>
                                <h4 class="mb-0" data-email-metric="failed">—</h4>
                                <p class="mb-0 text-body-secondary">Gagal</p>
                            </div>
                            <span class="avatar me-sm-6">
                                <span class="avatar-initial rounded bg-label-danger">
                                    <i class="icon-base ti tabler-mail-x icon-26px" aria-hidden="true"></i>
                                </span>
                            </span>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <h4 class="mb-0" data-email-metric="pending">—</h4>
                                <p class="mb-0 text-body-secondary">Menunggu / Proses</p>
                            </div>
                            <span class="avatar">
                                <span class="avatar-initial rounded bg-label-warning">
                                    <i class="icon-base ti tabler-clock icon-26px" aria-hidden="true"></i>
                                </span>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header border-bottom">
            <form class="row g-4 align-items-end" data-email-filters>
                <div class="col-sm-6 col-xl-2">
                    <label class="form-label" for="audit-email-frequency">Jenis laporan</label>
                    <select id="audit-email-frequency" name="frequency" class="form-select">
                        <option value="">Semua jenis</option>
                        <option value="daily">Harian</option>
                        <option value="monthly">Bulanan</option>
                    </select>
                </div>
                <div class="col-sm-6 col-xl-2">
                    <label class="form-label" for="audit-email-status">Status</label>
                    <select id="audit-email-status" name="status" class="form-select">
                        <option value="">Semua status</option>
                        <option value="sent">Terkirim</option>
                        <option value="failed">Gagal</option>
                        <option value="sending">Mengirim</option>
                        <option value="pending">Menunggu</option>
                    </select>
                </div>
                <div class="col-sm-6 col-xl-2">
                    <label class="form-label" for="audit-email-source">Pemicu</label>
                    <select id="audit-email-source" name="source" class="form-select">
                        <option value="">Semua pemicu</option>
                        <option value="scheduled">Otomatis terjadwal</option>
                        <option value="test">Tes manual</option>
                    </select>
                </div>
                <div class="col-sm-6 col-xl-2">
                    <label class="form-label" for="audit-email-from">Tanggal mulai</label>
                    <input id="audit-email-from" name="date_from" type="date" class="form-control">
                </div>
                <div class="col-sm-6 col-xl-2">
                    <label class="form-label" for="audit-email-to">Tanggal akhir</label>
                    <input id="audit-email-to" name="date_to" type="date" class="form-control">
                </div>
                <div class="col-sm-6 col-xl-2">
                    <div class="d-flex gap-2">
                        <button type="reset" class="btn btn-label-secondary flex-fill">Reset</button>
                        <button type="button" class="btn btn-label-primary flex-fill" data-email-refresh aria-label="Muat ulang">
                            <i class="icon-base ti tabler-refresh icon-16px" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div data-email-loading class="p-6 placeholder-glow" role="status">
            @foreach (range(1, 4) as $row)
                <div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>
            @endforeach
            <span class="visually-hidden">Memuat riwayat email…</span>
        </div>

        <div data-email-error class="alert alert-danger mx-6 mt-4 d-none" role="alert" hidden>
            <p data-email-message class="mb-3"></p>
            <button type="button" class="btn btn-sm btn-label-danger" data-email-retry>Coba lagi</button>
        </div>

        <div class="card-datatable d-none" data-email-table hidden>
            <table id="audit-emails-table" class="table align-middle">
                <caption class="visually-hidden">Daftar riwayat pengiriman email laporan</caption>
                <thead class="border-top">
                    <tr>
                        <th aria-label="Rincian baris"></th>
                        <th>Waktu (WIB)</th>
                        <th>Laporan &amp; Periode</th>
                        <th>Penerima</th>
                        <th>Pemicu</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    <div class="modal fade" id="audit-email-detail" tabindex="-1" aria-labelledby="audit-email-detail-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="audit-email-detail-title">Detail pengiriman email</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <dl class="row mb-4">
                        <dt class="col-sm-4 text-body-secondary">Status</dt>
                        <dd class="col-sm-8" data-email-detail-field="status"></dd>
                        <dt class="col-sm-4 text-body-secondary">Jenis &amp; Periode</dt>
                        <dd class="col-sm-8" data-email-detail-field="report"></dd>
                        <dt class="col-sm-4 text-body-secondary">Penerima</dt>
                        <dd class="col-sm-8 text-break" data-email-detail-field="recipient"></dd>
                        <dt class="col-sm-4 text-body-secondary">Pemicu</dt>
                        <dd class="col-sm-8" data-email-detail-field="source"></dd>
                        <dt class="col-sm-4 text-body-secondary">File lampiran</dt>
                        <dd class="col-sm-8 text-break" data-email-detail-field="filename"></dd>
                        <dt class="col-sm-4 text-body-secondary">Percobaan kirim</dt>
                        <dd class="col-sm-8" data-email-detail-field="attempts"></dd>
                        <dt class="col-sm-4 text-body-secondary">Waktu antre</dt>
                        <dd class="col-sm-8" data-email-detail-field="queued_at"></dd>
                        <dt class="col-sm-4 text-body-secondary">Waktu selesai</dt>
                        <dd class="col-sm-8" data-email-detail-field="finished_at"></dd>
                    </dl>
                    <div class="alert alert-danger mb-0 d-none" data-email-detail-error role="alert" hidden>
                        <strong class="d-block mb-1">Pesan error SMTP</strong>
                        <span class="text-break" data-email-detail-error-text></span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
</section>
