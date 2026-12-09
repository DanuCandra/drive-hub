{{-- Profile and password controls use Vuexy account settings components.  --}}
<div class="row g-6">
    <div class="col-xl-4 col-lg-5 col-md-5 order-1 order-md-0">
        <section class="card h-100">
            <div class="card-body">
                <div class="user-avatar-section"><div class="d-flex align-items-center flex-column"><div class="avatar avatar-xl mb-4"><span class="avatar-initial rounded bg-label-primary">{{ $profile['initials'] }}</span></div><div class="user-info text-center"><h5>{{ $profile['name'] }}</h5><span class="badge bg-label-secondary">{{ $profile['role'] }}</span></div></div></div>
                <h5 class="pb-4 border-bottom mb-4 mt-6">Detail akun.</h5>
                <div class="info-container"><ul class="list-unstyled mb-6"><li class="mb-2"><span class="h6">NIK:</span> <span>{{ $profile['nik'] }}</span></li><li class="mb-2"><span class="h6">Role:</span> <span>{{ $profile['role'] }}</span></li></ul></div>
            </div>
        </section>
    </div>
    <div class="col-xl-8 col-lg-7 col-md-7 order-0 order-md-1">
        <section class="card">
            <div class="card-header border-bottom">
                <h2 class="card-title h5 mb-0">Ganti kata sandi</h2>
            </div>
            <div class="card-body pt-6">
                <form id="admin-password-form" data-url="{{ route('api.v1.auth.password') }}" novalidate>
                    <div class="row mb-sm-6 mb-2">
                        <div class="col-md-6 mb-4 mb-sm-0">
                            <label class="form-label" for="admin-current_password">Kata sandi saat ini</label>
                            <div class="input-group input-group-merge form-password-toggle">
                                <input class="form-control" type="password" id="admin-current_password" name="current_password" autocomplete="current-password" aria-describedby="admin-current_password-error">
                                <button class="input-group-text" type="button" data-password-toggle="admin-current_password" aria-label="Tampilkan kata sandi saat ini" aria-pressed="false"><i class="icon-base ti tabler-eye-off icon-xs" aria-hidden="true"></i></button>
                            </div>
                            <div class="invalid-feedback d-none" id="admin-current_password-error" data-field-error="current_password" hidden></div>
                        </div>
                    </div>
                    <div class="row gy-sm-6 gy-2 mb-6">
                        @foreach (['password' => ['Kata sandi baru', 'new-password'], 'password_confirmation' => ['Ulangi kata sandi baru', 'new-password']] as $key => [$label, $autocomplete])
                            <div class="col-md-6">
                                <label class="form-label" for="admin-{{ $key }}">{{ $label }}</label>
                                <div class="input-group input-group-merge form-password-toggle">
                                    <input class="form-control" type="password" id="admin-{{ $key }}" name="{{ $key }}" autocomplete="{{ $autocomplete }}" aria-describedby="admin-{{ $key }}-error">
                                    <button class="input-group-text" type="button" data-password-toggle="admin-{{ $key }}" aria-label="Tampilkan {{ mb_strtolower($label) }}" aria-pressed="false"><i class="icon-base ti tabler-eye-off icon-xs" aria-hidden="true"></i></button>
                                </div>
                                @if ($key === 'password')<div class="form-text">Minimal 8 karakter.</div>@endif
                                <div class="invalid-feedback d-none" id="admin-{{ $key }}-error" data-field-error="{{ $key }}" hidden></div>
                            </div>
                        @endforeach
                    </div>
                    <button class="btn btn-primary" type="submit"><span class="spinner-border spinner-border-sm me-2 d-none" aria-hidden="true" hidden></span><span data-submit-label>Simpan kata sandi</span></button>
                </form>
            </div>
        </section>
    </div>
</div>
