{{-- Vuexy app-user-list.html: Users List Table. --}}
<section class="card" id="admin-accounts" data-can-create="{{ auth()->user()->can('master.accounts.create') ? 'true' : 'false' }}" data-can-edit="{{ auth()->user()->can('master.accounts.edit') ? 'true' : 'false' }}" data-can-delete="{{ auth()->user()->can('master.accounts.delete') ? 'true' : 'false' }}" data-url="{{ route('api.v1.accounts.index') }}" aria-busy="true">
    <div class="card-header border-bottom"><h5 class="card-title mb-0">Filter</h5><div class="d-flex justify-content-between align-items-center row pt-4 gap-4 gap-md-0">
        <div class="col-md-6 user_role"><label class="visually-hidden" for="account-role-filter">Role</label><select class="form-select text-capitalize" id="account-role-filter"><option value="">Semua role</option>@foreach (['it'=>'IT','ga'=>'GA','driver'=>'Driver','user'=>'User'] as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
        <div class="col-md-6 user_status"><label class="visually-hidden" for="account-status-filter">Status</label><select class="form-select text-capitalize" id="account-status-filter"><option value="">Semua status</option><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div>
    </div></div>
    <div class="alert alert-success mx-6 mt-5 d-none" id="account-feedback" role="status" hidden></div>
    <div data-accounts-state="loading" class="p-6 placeholder-glow" role="status">@foreach(range(1,5) as $row)<div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>@endforeach<span class="visually-hidden">Memuat akun…</span></div>
    <div data-accounts-state="error" class="alert alert-danger mx-6 mt-4 d-none" role="alert" hidden><p data-list-error></p><button class="btn btn-primary" id="account-retry" type="button">Coba lagi</button></div>
    <div class="card-datatable" id="account-results"><table class="datatables-users table" id="accounts-table"><caption class="visually-hidden">Daftar akun</caption><thead class="border-top"><tr><th></th><th>NIK</th><th>Nama</th><th>Role</th><th>Status</th><th>Aksi</th></tr></thead><tbody></tbody></table></div>
</section>
<div class="modal fade" tabindex="-1" id="account-editor" aria-labelledby="account-editor-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-simple modal-dialog-centered modal-edit-user"><div class="modal-content">
    
    <div class="modal-body"><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button><div class="text-center mb-6"><h4 class="mb-2" id="account-editor-title">Tambah akun</h4></div>
        <form id="account-editor-form" class="row g-6" novalidate>
            @foreach(['nik'=>'NIK','name'=>'Nama'] as $key=>$label)<div class="col-12 col-md-6"><label class="form-label" for="edit-account-{{ $key }}">{{ $label }}</label><input class="form-control" id="edit-account-{{ $key }}" name="{{ $key }}" maxlength="{{ $key === 'nik' ? 50 : 255 }}" autocomplete="off" required aria-describedby="edit-{{ $key }}-error"><div class="invalid-feedback" id="edit-{{ $key }}-error" data-error="{{ $key }}"></div></div>@endforeach
            <div class="col-12 col-md-6"><label class="form-label" for="edit-account-role">Role</label><select class="form-select" id="edit-account-role" name="role" aria-describedby="edit-role-error">@foreach(array_filter(['driver'=>'Driver','user'=>'User','ga'=>'GA','it'=>'IT'], fn ($label, $value) => $value !== 'it' || $role === 'it', ARRAY_FILTER_USE_BOTH) as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select><div class="invalid-feedback" id="edit-role-error" data-error="role"></div></div>
            <div class="col-12" id="account-password-field"><label class="form-label" for="edit-account-password">Kata sandi</label><div class="input-group input-group-merge"><input class="form-control" type="password" id="edit-account-password" name="password" autocomplete="new-password" aria-describedby="account-password-help edit-password-error"><button class="input-group-text" id="account-password-toggle" type="button" aria-label="Tampilkan kata sandi" aria-pressed="false"><i class="icon-base ti tabler-eye-off" aria-hidden="true"></i></button></div><small class="text-body-secondary" id="account-password-help">Minimal 8 karakter.</small><div class="invalid-feedback d-none" id="edit-password-error" data-error="password"></div></div>
            <div class="col-12 col-md-6"><label class="form-label" for="edit-account-active">Status</label><select class="form-select" id="edit-account-active" name="is_active" aria-describedby="edit-is_active-error"><option value="1">Aktif</option><option value="0">Nonaktif</option></select><div class="invalid-feedback" id="edit-is_active-error" data-error="is_active"></div></div>
            <div class="alert alert-danger d-none" data-form-error role="alert" hidden></div>
            <div class="col-12 text-center"><button type="submit" class="btn btn-primary me-3" data-save>Simpan</button><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Batal</button></div>
        </form>
    </div>
    </div></div>
</div>
<x-admin.modal id="account-delete" title="Hapus akun">
    <p id="account-delete-text"></p><div class="alert alert-danger d-none" id="account-delete-error" role="alert" hidden></div>
    <x-slot:footer><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-danger" id="account-delete-confirm" type="button">Hapus</button></x-slot:footer>
</x-admin.modal>
