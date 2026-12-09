{{-- Vuexy cards, switches and form repeater controls. --}}
<section id="admin-report-schedules" data-url="{{ route('api.v1.admin.report-schedules.index') }}" data-deliveries-url="{{ route('api.v1.admin.report-schedules.deliveries') }}" aria-busy="true">
    <div class="row g-6 placeholder-glow" data-schedules-loading role="status">
        <span class="visually-hidden">Memuat jadwal email…</span>
        @foreach (range(1, 2) as $column)
            <div class="col-xl-6"><div class="card"><div class="card-body"><span class="placeholder col-5 mb-6"></span><span class="placeholder col-12 mb-3 py-3"></span><span class="placeholder col-12 py-3"></span></div></div></div>
        @endforeach
    </div>
    <div data-schedules-error class="alert alert-danger d-none" role="alert" hidden>
        <p class="mb-3" data-schedules-error-message></p><button data-schedules-retry class="btn btn-sm btn-label-danger" type="button">Coba lagi</button>
    </div>
    <div data-schedules-ready class="row g-6 d-none" hidden>
        @foreach (['daily' => ['Harian', 'Data absensi hari sebelumnya'], 'monthly' => ['Bulanan', 'Rekap jam kerja per driver']] as $frequency => [$label, $period])
            <div class="col-xl-6">
                <section class="card h-100" aria-labelledby="{{ $frequency }}-schedule-title">
                    <div class="card-header border-bottom d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div>
                            <h2 class="card-title h5 mb-1" id="{{ $frequency }}-schedule-title">{{ $label }}</h2>
                            <p class="text-body-secondary mb-0">{{ $period }}</p>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            @can(\App\AdminPermissions::reportGroup($frequency).'.view')
                                <a class="btn btn-sm btn-label-secondary" href="{{ route('admin.reports.'.$frequency.'.email-preview', ['role' => $role]) }}" target="_blank" rel="noopener"><i class="icon-base ti tabler-eye icon-16px me-1" aria-hidden="true"></i>Pratinjau email</a>
                            @endcan
                            @if ($frequency === 'monthly' && auth()->user()->can(['reports.monthly.view', 'reports.monthly.export']))
                                <a class="btn btn-sm btn-label-secondary" href="{{ route('admin.reports.monthly.email-workbook', ['role' => $role]) }}"><i class="icon-base ti tabler-download icon-16px me-1" aria-hidden="true"></i>Unduh Excel</a>
                            @endif
                        </div>
                    </div>
                    <form class="card-body pt-6" data-schedule="{{ $frequency }}" data-label="{{ $label }}" data-update-url="{{ route('api.v1.admin.report-schedules.update', ['frequency' => $frequency]) }}" data-test-url="{{ route('api.v1.admin.report-schedules.test', ['frequency' => $frequency]) }}" novalidate>
                        <fieldset disabled>
                            <div class="form-check form-switch mb-5">
                                <input type="checkbox" class="form-check-input" id="{{ $frequency }}-schedule-enabled" name="is_enabled">
                                <label class="form-check-label" for="{{ $frequency }}-schedule-enabled">Jadwal aktif</label>
                            </div>
                            @if ($frequency === 'monthly')
                                <div class="mb-4">
                                    <label class="form-label" for="monthly-period-mode">Periode laporan</label>
                                    <select class="form-select" id="monthly-period-mode" name="period_mode" aria-describedby="monthly-period-mode-error">
                                        <option value="previous">Bulan sebelumnya (otomatis)</option>
                                        <option value="custom">Rentang tanggal (sekali kirim)</option>
                                    </select>
                                    <div id="monthly-period-mode-error" class="invalid-feedback" data-field-error="period_mode"></div>
                                </div>
                                <div class="row g-4 mb-4 d-none" data-custom-period hidden>
                                    @foreach (['period_start' => 'Tanggal mulai', 'period_end' => 'Tanggal akhir'] as $field => $fieldLabel)
                                        <div class="col-sm-6">
                                            <label class="form-label" for="{{ $field }}">{{ $fieldLabel }}</label>
                                            <input type="date" class="form-control" id="{{ $field }}" name="{{ $field }}" aria-describedby="{{ $field }}-error">
                                            <div id="{{ $field }}-error" class="invalid-feedback" data-field-error="{{ $field }}"></div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            <div class="row g-4 mb-6">
                                <div class="col-sm-6">
                                    <label class="form-label" for="{{ $frequency }}-send-time">Jam kirim (WIB)</label>
                                    <input type="time" class="form-control" id="{{ $frequency }}-send-time" name="send_time" required aria-describedby="{{ $frequency }}-send-time-error">
                                    <div id="{{ $frequency }}-send-time-error" class="invalid-feedback" data-field-error="send_time"></div>
                                </div>
                                @if ($frequency === 'monthly')
                                    <div class="col-sm-6" data-recurring-send-day>
                                        <label class="form-label" for="monthly-send-day">Tanggal kirim</label>
                                        <select class="form-select" id="monthly-send-day" name="day_of_month" required aria-describedby="monthly-send-day-error monthly-send-day-hint">
                                            @for ($day = 1; $day <= 31; $day++)
                                                <option value="{{ $day }}">{{ $day }}</option>
                                            @endfor
                                        </select>
                                        <div id="monthly-send-day-error" class="invalid-feedback" data-field-error="day_of_month"></div>
                                        <div id="monthly-send-day-hint" class="form-text" hidden>Tanggal terakhir jika bulan lebih pendek.</div>
                                    </div>
                                    <div class="col-sm-6 d-none" data-custom-send-date hidden>
                                        <label class="form-label" for="monthly-send-date">Tanggal kirim</label>
                                        <input type="date" class="form-control" id="monthly-send-date" name="send_on_date" aria-describedby="monthly-send-date-error">
                                        <div id="monthly-send-date-error" class="invalid-feedback" data-field-error="send_on_date"></div>
                                    </div>
                                @endif
                            </div>
                            <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between mb-3">
                                <h3 class="h6 mb-0">Penerima email</h3>
                                <button type="button" class="btn btn-sm btn-label-primary d-none" data-recipient-add hidden><i class="icon-base ti tabler-plus icon-16px me-1" aria-hidden="true"></i>Tambah email</button>
                            </div>
                            <p class="text-body-secondary mb-0" data-recipients-empty>Belum ada penerima.</p>
                            <div class="d-grid gap-3" data-recipient-list></div>
                            <div class="small text-danger mt-2" data-field-error="recipients" role="alert" hidden></div>
                        </fieldset>
                        <div class="d-flex flex-wrap gap-3 mt-6">
                            <button type="submit" class="btn btn-primary d-none" data-schedule-save hidden>Simpan</button>
                            <button type="button" class="btn btn-label-secondary d-none" data-schedule-test hidden>Kirim uji</button>
                        </div>
                        <button type="button" class="btn btn-label-danger mt-3 d-none" data-schedule-reload hidden>Muat ulang</button>
                    </form>
                </section>
            </div>
        @endforeach
        <div class="col-12">
            <section class="card" aria-labelledby="report-delivery-title" data-delivery-panel>
                <div class="card-header border-bottom">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <h2 class="card-title h5 mb-0" id="report-delivery-title">Riwayat pengiriman</h2>
                        <button type="button" class="btn btn-sm btn-label-secondary" data-delivery-refresh>
                            <i class="icon-base ti tabler-refresh icon-16px me-1" aria-hidden="true"></i>Muat ulang
                        </button>
                    </div>
                    <form class="row g-4 align-items-end pt-4" data-delivery-filters>
                        <div class="col-sm-6 col-md-4">
                            <label class="form-label" for="delivery-frequency-filter">Jenis laporan</label>
                            <select id="delivery-frequency-filter" name="frequency" class="form-select">
                                <option value="">Semua jenis</option>
                                <option value="daily">Harian</option>
                                <option value="monthly">Bulanan</option>
                            </select>
                        </div>
                        <div class="col-sm-6 col-md-4">
                            <label class="form-label" for="delivery-status-filter">Status</label>
                            <select id="delivery-status-filter" name="status" class="form-select">
                                <option value="">Semua status</option>
                                <option value="sent">Terkirim</option>
                                <option value="failed">Gagal</option>
                                <option value="sending">Mengirim</option>
                                <option value="pending">Dalam antrean</option>
                            </select>
                        </div>
                        <div class="col-md-4 col-lg-auto">
                            <button type="reset" class="btn btn-label-secondary w-100">Reset filter</button>
                        </div>
                    </form>
                </div>
                <div class="p-6 placeholder-glow" data-delivery-loading role="status">
                    @foreach (range(1, 4) as $row)
                        <div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>
                    @endforeach
                    <span class="visually-hidden">Memuat riwayat pengiriman…</span>
                </div>
                <div class="alert alert-danger mx-6 mt-4 d-none" data-delivery-error role="alert" hidden>
                    <p class="mb-3" data-delivery-error-message></p>
                    <button type="button" class="btn btn-sm btn-label-danger" data-delivery-retry>Coba lagi</button>
                </div>
                <div class="card-datatable d-none" data-delivery-table hidden>
                    <table id="report-deliveries-table" class="table align-middle">
                        <caption class="visually-hidden">Riwayat pengiriman email laporan</caption>
                        <thead class="border-top">
                            <tr>
                                <th aria-label="Rincian baris"></th>
                                <th>Waktu (WIB)</th>
                                <th>Laporan</th>
                                <th>Penerima</th>
                                <th>Percobaan</th>
                                <th>Status</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </section>
        </div>
    </div>
    <div class="modal fade" id="report-test-dialog" tabindex="-1" aria-hidden="true" aria-labelledby="report-test-title">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form class="modal-content" data-report-test-form>
                <div class="modal-header">
                    <h2 class="modal-title h5" id="report-test-title">Kirim email uji</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <label for="report-test-recipient" class="form-label">Email penerima</label>
                    <select id="report-test-recipient" class="form-select" name="email" required aria-describedby="report-test-help"></select>
                    <div class="form-text" id="report-test-help">Penerima akan mendapat email dengan lampiran Excel.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Kirim email uji</button>
                </div>
            </form>
        </div>
    </div>
    <datalist id="report-recipient-options"></datalist>
    <template data-recipient-template>
        <div data-recipient-row>
            <div class="d-flex gap-2">
                <input type="email" class="form-control" name="recipients[]" list="report-recipient-options" maxlength="254" placeholder="nama@perusahaan.com" required>
                <button type="button" class="btn btn-label-secondary btn-icon" data-recipient-remove aria-label="Hapus email penerima"><i class="icon-base ti tabler-x icon-18px" aria-hidden="true"></i></button>
            </div>
            <div class="invalid-feedback" data-recipient-error hidden></div>
        </div>
    </template>
</section>
