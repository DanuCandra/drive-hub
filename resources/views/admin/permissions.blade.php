{{-- Vuexy form-layouts-sticky.html and native form-check controls. --}}
<section id="admin-permissions" data-url="{{ route('api.v1.permissions.show') }}" data-can-edit="{{ $role === 'it' ? 'true' : 'false' }}" aria-busy="true">
    <div data-permissions-state="loading" class="card p-6 placeholder-glow" role="status">
        @foreach(range(1, 4) as $row)<div class="placeholder col-12 py-6 mb-4" aria-hidden="true"></div>@endforeach
        <span class="visually-hidden">Memuat hak akses...</span>
    </div>
    <div data-permissions-state="error" class="alert alert-danger d-none" role="alert" hidden>
        <p data-permissions-error></p><button type="button" class="btn btn-primary" id="permissions-retry">Coba lagi</button>
    </div>
    <form id="permissions-form" class="card d-none" data-permissions-state="ready" hidden>
        <div class="card-header sticky-element bg-label-secondary d-flex align-items-center justify-content-between flex-wrap gap-4">
            <div class="d-flex align-items-center gap-3"><div class="avatar"><span class="avatar-initial rounded bg-label-primary"><i class="icon-base ti tabler-shield-check icon-24px" aria-hidden="true"></i></span></div><h5 class="card-title mb-0">GA</h5><span class="badge bg-label-warning d-none" id="permissions-dirty" role="status" hidden>Belum disimpan</span></div>
            @if($role === 'it')
            <div class="d-flex gap-3"><button type="button" class="btn btn-label-secondary" id="permissions-reset" disabled>Batal</button><button type="submit" class="btn btn-primary" id="permissions-save" disabled><i class="icon-base ti tabler-check icon-18px me-2" aria-hidden="true"></i><span>Simpan</span></button></div>
            @endif
        </div>
        <div class="card-body pt-6">
            <div class="alert alert-success d-none" id="permissions-success" role="status" hidden>Hak akses disimpan.</div>
            <div class="alert alert-danger d-none" id="permissions-form-error" role="alert" hidden><p class="mb-0" id="permissions-error-message"></p><button type="button" class="btn btn-label-danger mt-3 d-none" id="permissions-reload" hidden>Muat ulang</button></div>
            <div class="row mb-6"><div class="col-md-6"><div class="input-group input-group-merge"><span class="input-group-text"><i class="icon-base ti tabler-search icon-20px" aria-hidden="true"></i></span><input class="form-control" type="search" id="permissions-search" placeholder="Cari menu" aria-label="Cari menu hak akses" autocomplete="off" maxlength="100" aria-controls="permissions-options"></div></div></div>
            <div id="permissions-options" class="d-flex flex-column gap-6"></div>
            <div class="text-center py-12 d-none" id="permissions-empty" role="status" hidden><i class="icon-base ti tabler-search icon-32px text-body-secondary mb-3" aria-hidden="true"></i><p class="mb-0 text-body-secondary">Menu tidak ditemukan.</p></div>
        </div>
    </form>
</section>
