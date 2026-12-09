{{-- Vuexy horizontal account settings form. --}}
<section id="admin-smtp-settings" class="card" aria-labelledby="smtp-heading"
    data-url="{{ route('api.v1.admin.smtp.show') }}" data-test-url="{{ route('api.v1.admin.smtp.test') }}">
    <div class="card-header border-bottom d-flex flex-wrap align-items-center gap-3">
        <h2 class="card-title h5 mb-0" id="smtp-heading">Konfigurasi koneksi</h2>
        <span class="badge bg-label-secondary d-none" data-smtp-empty hidden>Belum dikonfigurasi</span>
    </div>
    <div class="card-body pt-6">
        <div class="placeholder-glow" data-smtp-loading role="status">
            <span class="visually-hidden">Memuat pengaturan SMTP…</span>
            @foreach (range(1, 3) as $row)
                <span class="placeholder col-12 mb-5 py-3" aria-hidden="true"></span>
            @endforeach
        </div>
        <div class="alert alert-danger d-none mb-0" data-smtp-load-error role="alert" hidden>
            <p class="mb-3" data-smtp-load-message></p>
            <button type="button" class="btn btn-sm btn-label-danger" data-smtp-retry>Coba lagi</button>
        </div>
        <form class="d-none" data-smtp-form hidden novalidate>
            <fieldset data-smtp-fields>
                <div class="row g-5 mb-6">
                    <div class="col-md-6">
                        <label class="form-label" for="smtp-host">Host SMTP</label>
                        <input id="smtp-host" class="form-control" name="host" type="text" maxlength="253" placeholder="smtp.example.com" required aria-describedby="smtp-host-error">
                        <div id="smtp-host-error" class="invalid-feedback" data-smtp-field-error="host"></div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="smtp-port">Port</label>
                        <input id="smtp-port" class="form-control" name="port" type="number" min="1" max="65535" step="1" required aria-describedby="smtp-port-error">
                        <div id="smtp-port-error" class="invalid-feedback" data-smtp-field-error="port"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="smtp-encryption">Enkripsi</label>
                        <select id="smtp-encryption" class="form-select" name="encryption" required aria-describedby="smtp-encryption-error">
                            <option value="starttls">STARTTLS</option>
                            <option value="tls">TLS/SSL</option>
                            <option value="none">Tanpa enkripsi (relay internal)</option>
                        </select>
                        <div id="smtp-encryption-error" class="invalid-feedback" data-smtp-field-error="encryption"></div>
                    </div>
                </div>
                <div class="row g-5 mb-6" data-smtp-credentials>
                    <div class="col-md-6">
                        <label class="form-label" for="smtp-username">Nama pengguna</label>
                        <input id="smtp-username" class="form-control" name="username" type="text" maxlength="254" autocomplete="off" aria-describedby="smtp-username-error">
                        <div id="smtp-username-error" class="invalid-feedback" data-smtp-field-error="username"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="smtp-password">Kata sandi SMTP</label>
                        <div class="input-group input-group-merge form-password-toggle">
                            <input id="smtp-password" class="form-control" name="password" type="password" maxlength="1024" autocomplete="new-password" aria-describedby="smtp-password-error smtp-password-hint">
                            <button class="input-group-text" type="button" data-smtp-password-toggle aria-label="Tampilkan kata sandi SMTP" aria-pressed="false"><i class="icon-base ti tabler-eye-off icon-xs" aria-hidden="true"></i></button>
                        </div>
                        <div id="smtp-password-error" class="invalid-feedback" data-smtp-field-error="password"></div>
                        <div id="smtp-password-hint" class="form-text" data-smtp-password-hint>Isi jika server memerlukan autentikasi.</div>
                    </div>
                </div>
                <div class="row g-5 border-top pt-1 mb-6">
                    <div class="col-md-6">
                        <label class="form-label" for="smtp-from-address">Email pengirim</label>
                        <input id="smtp-from-address" class="form-control" name="from_address" type="email" maxlength="254" placeholder="drivehub@example.com" required aria-describedby="smtp-from-address-error">
                        <div id="smtp-from-address-error" class="invalid-feedback" data-smtp-field-error="from_address"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="smtp-from-name">Nama pengirim</label>
                        <input id="smtp-from-name" class="form-control" name="from_name" type="text" maxlength="150" required aria-describedby="smtp-from-name-error">
                        <div id="smtp-from-name-error" class="invalid-feedback" data-smtp-field-error="from_name"></div>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-3">
                    <button class="btn btn-primary" type="submit" data-smtp-save><i class="icon-base ti tabler-device-floppy icon-18px me-2" aria-hidden="true"></i><span>Simpan</span></button>
                    <button class="btn btn-outline-primary" type="button" data-smtp-test><i class="icon-base ti tabler-plug icon-18px me-2" aria-hidden="true"></i><span>Tes koneksi</span></button>
                </div>
            </fieldset>
            <button class="btn btn-sm btn-label-danger mt-4 d-none" type="button" data-smtp-reload hidden>Muat ulang</button>
        </form>
    </div>
</section>
