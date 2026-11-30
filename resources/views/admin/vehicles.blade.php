{{-- Vuexy app-user-list table and app-user-view-account edit modal. --}}
<section class="card" id="admin-vehicles" data-url="{{ route('api.v1.vehicles.index') }}" data-can-create="{{ auth()->user()->can('master.vehicles.create') ? 'true' : 'false' }}" data-can-edit="{{ auth()->user()->can('master.vehicles.edit') ? 'true' : 'false' }}" data-can-delete="{{ auth()->user()->can('master.vehicles.delete') ? 'true' : 'false' }}" aria-busy="true">
    <div class="alert alert-success mx-6 mt-4 d-none" id="vehicle-feedback" role="status" hidden></div>
    <div data-vehicles-state="loading" class="p-6 placeholder-glow" role="status">@foreach(range(1,5) as $row)<div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>@endforeach<span class="visually-hidden">Memuat kendaraan…</span></div>
    <div data-vehicles-state="error" class="alert alert-danger mx-6 mt-4 d-none" role="alert" hidden><p id="vehicle-list-error"></p><button class="btn btn-primary" id="vehicle-retry" type="button">Coba lagi</button></div>
    <div class="card-datatable"><table class="datatables-vehicles table" id="vehicles-table"><caption class="visually-hidden">Daftar kendaraan</caption><thead class="border-top"><tr><th></th><th>Plat nomor</th><th>Brand</th><th>Model</th><th>Aksi</th></tr></thead><tbody></tbody></table></div>
</section>
<div class="modal fade" id="vehicle-editor" tabindex="-1" aria-labelledby="vehicle-editor-title" aria-hidden="true"><div class="modal-dialog modal-lg modal-simple modal-dialog-centered modal-edit-user"><div class="modal-content"><div class="modal-body">
    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Tutup"></button><div class="text-center mb-6"><h4 class="mb-2" id="vehicle-editor-title">Tambah kendaraan</h4></div>
    <form id="vehicle-editor-form" class="row g-6" novalidate>
        @foreach (['plate_number'=>['Plat nomor',20,'H 1234 AB'],'brand'=>['Brand',80,'Toyota'],'model'=>['Model',100,'Innova Reborn']] as $field=>[$label,$max,$placeholder])
        <div class="col-12 {{ $field === 'plate_number' ? '' : 'col-md-6' }}"><label class="form-label" for="vehicle-{{ $field }}">{{ $label }}</label><input class="form-control" id="vehicle-{{ $field }}" name="{{ $field }}" maxlength="{{ $max }}" placeholder="{{ $placeholder }}" autocomplete="off" @if($field === 'plate_number') autocapitalize="characters" @endif required aria-describedby="vehicle-{{ $field }}-error"><div class="invalid-feedback" id="vehicle-{{ $field }}-error" data-field-error="{{ $field }}"></div></div>
        @endforeach
        <div class="col-12"><div class="alert alert-danger d-none" id="vehicle-form-error" role="alert" hidden></div></div>
        <div class="col-12 text-center"><button type="submit" class="btn btn-primary me-3" id="vehicle-save">Simpan</button><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal" id="vehicle-cancel">Batal</button></div>
    </form>
</div></div></div></div>
<x-admin.modal id="vehicle-delete" title="Hapus kendaraan"><p id="vehicle-delete-text"></p><div class="alert alert-danger d-none" id="vehicle-delete-error" role="alert" hidden></div><x-slot:footer><button class="btn btn-label-secondary" type="button" data-bs-dismiss="modal">Batal</button><button class="btn btn-danger" type="button" id="vehicle-delete-confirm">Hapus</button></x-slot:footer></x-admin.modal>
