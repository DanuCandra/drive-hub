{{-- Vuexy user-list DataTable, edit-user modal, and Select2 controls. --}}
<section class="card" id="admin-drivers" data-url="{{ route('api.v1.drivers.index') }}" data-options-url="{{ route('api.v1.drivers.options', ['type'=>'accounts']) }}" data-vehicles-url="{{ route('api.v1.drivers.options', ['type'=>'vehicles']) }}" data-can-create="{{ auth()->user()->can('master.drivers.create') ? 'true' : 'false' }}" data-can-edit="{{ auth()->user()->can('master.drivers.edit') ? 'true' : 'false' }}" data-can-delete="{{ auth()->user()->can('master.drivers.delete') ? 'true' : 'false' }}" aria-busy="true">
    <div data-drivers-state="loading" class="p-6 placeholder-glow" role="status">@foreach(range(1,5) as $row)<div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>@endforeach<span class="visually-hidden">Memuat Driver…</span></div>
    <div data-drivers-state="error" class="alert alert-danger mx-6 mt-4 d-none" role="alert" hidden><p class="mb-3" id="driver-list-error"></p><button class="btn btn-sm btn-label-danger" id="driver-retry" type="button">Coba lagi</button></div>
    <div class="card-datatable"><table class="datatables-drivers table" id="drivers-table"><caption class="visually-hidden">Daftar Driver</caption><thead class="border-top"><tr><th></th><th>Driver</th><th>Kendaraan default</th><th>Asal kendaraan</th><th>Clock Out oleh</th><th>Aksi</th></tr></thead><tbody></tbody></table></div>
</section>
<div class="modal fade" id="driver-editor" tabindex="-1" aria-labelledby="driver-editor-title" aria-hidden="true"><div class="modal-dialog modal-lg modal-simple modal-dialog-centered modal-edit-user"><div class="modal-content"><div class="modal-body">
    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Tutup"></button><div class="text-center mb-6"><h4 class="mb-2" id="driver-editor-title">Tambah Driver</h4></div>
    <form id="driver-editor-form" class="row g-6" novalidate>
        <div class="col-12"><label class="form-label" for="driver-account">Akun Driver</label><select class="select2 form-select" id="driver-account" name="user_id" aria-describedby="driver-user_id-error"><option value=""></option></select><div class="invalid-feedback" id="driver-user_id-error" data-field-error="user_id"></div>@can('master.accounts.view')<a class="small d-inline-block mt-2" id="driver-accounts-link" href="{{ route('admin.workspace', ['role'=>$role,'section'=>'accounts']) }}">Kelola akun</a>@endcan</div>
        <div class="col-12"><label class="form-label" for="driver-vehicle">Kendaraan default</label><select class="select2 form-select" id="driver-vehicle" name="default_vehicle_id" aria-describedby="driver-default_vehicle_id-error"><option value=""></option></select><div class="invalid-feedback" id="driver-default_vehicle_id-error" data-field-error="default_vehicle_id"></div></div>
        <div class="col-12">
            <label class="form-label" for="driver-vehicle-origin">Asal kendaraan default</label>
            <select class="form-select" id="driver-vehicle-origin" name="default_vehicle_origin" aria-describedby="driver-vehicle-origin-error">
                <option value="">Belum diatur</option>
                <option value="AST">AST (Clock Out oleh Security)</option>
                <option value="MESS">MESS (Clock Out oleh User)</option>
            </select>
            <div class="invalid-feedback" id="driver-vehicle-origin-error" data-field-error="default_vehicle_origin"></div>
        </div>
        <div class="col-12 d-none" id="driver-users-group" hidden><span class="form-label d-block" id="driver-users-label">Clock Out oleh</span><div class="d-flex flex-wrap gap-2" id="driver-users" aria-labelledby="driver-users-label"></div></div>
        <div class="col-12"><div class="alert alert-danger d-none" id="driver-options-error" role="alert" hidden></div></div>
        <div class="col-12 text-center"><button type="submit" class="btn btn-primary me-3" id="driver-save">Simpan</button><button class="btn btn-label-secondary" type="button" data-bs-dismiss="modal" id="driver-cancel">Batal</button></div>
    </form>
</div></div></div></div>
<x-admin.modal id="driver-delete" title="Hapus Driver"><p id="driver-delete-text"></p><x-slot:footer><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Batal</button><button type="button" class="btn btn-danger" id="driver-delete-confirm">Hapus</button></x-slot:footer></x-admin.modal>
