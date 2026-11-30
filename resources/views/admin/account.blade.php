{{-- Profile and password controls use Vuexy account settings components. --}}
<div class="row g-6">
    <div class="col-xl-4 col-lg-5 col-md-5 order-1 order-md-0">
        <section class="card h-100">
            <div class="card-body">
                <div class="user-avatar-section"><div class="d-flex align-items-center flex-column"><div class="avatar avatar-xl mb-4"><span class="avatar-initial rounded bg-label-primary">{{ $profile['initials'] }}</span></div><div class="user-info text-center"><h5>{{ $profile['name'] }}</h5><span class="badge bg-label-secondary">{{ $profile['role'] }}</span></div></div></div>
                <h5 class="pb-4 border-bottom mb-4 mt-6">Detail akun</h5>
                <div class="info-container"><ul class="list-unstyled mb-6"><li class="mb-2"><span class="h6">NIK:</span> <span>{{ $profile['nik'] }}</span></li><li class="mb-2"><span class="h6">Role:</span> <span>{{ $profile['role'] }}</span></li></ul></div>
            </div>
        </section>
    </div>
    <div class="col-xl-8 col-lg-7 col-md-7 order-0 order-md-1">
        <section class="card">
            <h2 class="h5 card-header">Ganti kata sandi</h2>
            <div class="card-body">
                <form id="admin-password-form" data-url="{{ route('api.v1.auth.password') }}" novalidate>
                    <div class="row">
                        @foreach (['current_password' => ['Kata sandi saat ini', 'current-password'], 'password' => ['Kata sandi baru', 'new-password'], 'password_confirmation' => ['Ulangi kata sandi baru', 'new-password']] as $key => [$label, $autocomplete])
                            <div class="mb-6 col-md-6">
                                <label class="form-label" for="admin-{{ $key }}">{{ $label }}</label>
                                <div class="input-group input-group-merge form-password-toggle">
                                    <input class="form-control" type="password" id="admin-{{ $key }}" name="{{ $key }}" autocomplete="{{ $autocomplete }}" aria-describedby="admin-{{ $key }}-error">
                                    <button class="input-group-text" type="button" data-password-toggle="admin-{{ $key }}" aria-label="Tampilkan {{ mb_strtolower($label) }}" aria-pressed="false"><i class="icon-base ti tabler-eye-off icon-xs" aria-hidden="true"></i></button>
                                </div>
                                @if ($key === 'password')<small class="text-body-secondary">Minimal 8 karakter.</small>@endif
                                <div class="invalid-feedback d-none" id="admin-{{ $key }}-error" data-field-error="{{ $key }}" hidden></div>
                            </div>
                        @endforeach
                    </div>
                    <p class="text-success" id="admin-password-success" role="status" hidden>Kata sandi diperbarui.</p>
                    <div class="alert alert-danger" id="admin-password-error" role="alert" hidden></div>
                    <button class="btn btn-primary" type="submit"><span class="spinner-border spinner-border-sm me-2 d-none" aria-hidden="true" hidden></span><span data-submit-label>Simpan kata sandi</span></button>
                </form>
            </div>
        </section>
    </div>
</div>
