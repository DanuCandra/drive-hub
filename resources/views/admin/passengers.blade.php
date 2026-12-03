{{-- Vuexy user-list DataTable, edit-user modal, and Select2 controls. --}}

<section class="card" id="admin-passengers"
    data-url="{{ route('api.v1.passengers.index') }}"
    data-options-url="{{ route('api.v1.passengers.options', ['type'=>'accounts']) }}"
    data-drivers-url="{{ route('api.v1.passengers.options', ['type'=>'drivers']) }}"
    data-mess-url="{{ route('api.v1.passengers.options', ['type'=>'mess']) }}"
    data-standards-url="{{ route('api.v1.passengers.standards.update', ['passenger'=>'__id__']) }}"
    data-can-standards="{{ auth()->user()->can('master.standards.view') ? 'true' : 'false' }}"
    data-standards-create="{{ auth()->user()->can('master.standards.create') ? 'true' : 'false' }}"
    data-standards-edit="{{ auth()->user()->can('master.standards.edit') ? 'true' : 'false' }}"
    data-standards-delete="{{ auth()->user()->can('master.standards.delete') ? 'true' : 'false' }}"
    data-can-create="{{ auth()->user()->can('master.passengers.create') ? 'true' : 'false' }}"
    data-can-edit="{{ auth()->user()->can('master.passengers.edit') ? 'true' : 'false' }}"
    data-can-delete="{{ auth()->user()->can('master.passengers.delete') ? 'true' : 'false' }}"
    aria-busy="true">

    <div class="alert alert-success mx-6 mt-4 d-none" id="passenger-feedback" role="status" hidden></div>

    <div data-passengers-state="loading" class="p-6 placeholder-glow" role="status">@foreach(range(1,5) as $row)<div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>@endforeach<span class="visually-hidden">Memuat User…</span></div>

    <div data-passengers-state="error" class="alert alert-danger mx-6 mt-4 d-none" role="alert" hidden><p id="passenger-list-error"></p><button class="btn btn-primary" id="passenger-retry" type="button">Coba lagi</button></div>

    <div class="card-datatable"><table class="datatables-passengers table" id="passengers-table"><caption class="visually-hidden">Daftar User</caption><thead class="border-top"><tr><th></th><th>User</th><th>Driver default</th><th>Asal kendaraan</th><th>Jam jemput</th><th>AST → User</th><th>User → AST</th><th>Aksi</th></tr></thead><tbody></tbody></table></div>

</section>

<div class="modal fade" id="passenger-editor" tabindex="-1" aria-labelledby="passenger-editor-title" aria-hidden="true"><div class="modal-dialog modal-lg modal-simple modal-dialog-centered modal-edit-user"><div class="modal-content"><div class="modal-body">

    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Tutup"></button><div class="text-center mb-6"><h4 class="mb-2" id="passenger-editor-title">Tambah User</h4></div>

    <form id="passenger-editor-form" class="row g-6" novalidate>

        <div class="col-12"><label class="form-label" for="passenger-account">Akun User</label><select class="select2 form-select" id="passenger-account" name="user_id" aria-describedby="passenger-user_id-error"><option value=""></option></select><div class="invalid-feedback" id="passenger-user_id-error" data-field-error="user_id"></div>@can('master.accounts.view')<a class="small d-inline-block mt-2" id="passenger-accounts-link" href="{{ route('admin.workspace', ['role'=>$role,'section'=>'accounts']) }}">Kelola akun</a>@endcan</div>

        <div class="col-12"><label class="form-label" for="passenger-driver">Driver default</label><select class="select2 form-select" id="passenger-driver" name="default_driver_id"><option value=""></option></select><div class="invalid-feedback" data-field-error="default_driver_id"></div></div>

        <div class="col-md-6"><label class="form-label" for="passenger-origin">Asal kendaraan</label><select class="form-select" id="passenger-origin" name="default_origin_type"><option value="AST">AST</option><option value="MESS">MESS</option></select><div class="invalid-feedback" data-field-error="default_origin_type"></div></div>

        <div class="col-md-6"><label class="form-label" for="passenger-time">Jam jemput</label><input class="form-control" type="time" step="60" id="passenger-time" name="pickup_time"><div class="invalid-feedback" data-field-error="pickup_time"></div></div>

        <div class="col-12" id="passenger-mess-field"><label class="form-label" for="passenger-mess">MESS</label><select class="select2 form-select" id="passenger-mess" name="mess_location_id"><option value=""></option></select><div class="invalid-feedback" data-field-error="mess_location_id"></div></div>

        @can('master.standards.view')
            <fieldset class="col-12 d-none" id="passenger-standard-fields" hidden>
                <legend class="form-label mb-3">Standar waktu</legend>
                <div class="row g-4">
                    @foreach (['outbound_minutes' => 'AST → User', 'return_minutes' => 'User → AST'] as $field => $label)
                        <div class="col-md-6">
                            <label class="form-label" for="passenger-{{ $field }}">{{ $label }}</label>
                            <div class="input-group has-validation">
                                <input class="form-control" type="number" id="passenger-{{ $field }}" name="{{ $field }}" min="0" max="2147483647" step="1" placeholder="Belum diatur" aria-describedby="passenger-{{ $field }}-unit passenger-{{ $field }}-error">
                                <span class="input-group-text" id="passenger-{{ $field }}-unit">menit</span>
                                <div class="invalid-feedback" id="passenger-{{ $field }}-error" data-field-error="{{ $field }}"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </fieldset>
        @endcan

        <div class="col-12"><div class="alert alert-danger d-none" id="passenger-form-error" role="alert" hidden></div><div class="alert alert-danger d-none" id="passenger-options-error" role="alert" hidden></div></div>

        <div class="col-12 text-center"><button type="submit" class="btn btn-primary me-3" id="passenger-save">Simpan</button><button class="btn btn-label-secondary" type="button" data-bs-dismiss="modal" id="passenger-cancel">Batal</button></div>

    </form>

</div></div></div></div>

<x-admin.modal id="passenger-delete" title="Hapus User"><p id="passenger-delete-text"></p><div class="alert alert-danger d-none" id="passenger-delete-error" role="alert" hidden></div><x-slot:footer><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Batal</button><button type="button" class="btn btn-danger" id="passenger-delete-confirm">Hapus</button></x-slot:footer></x-admin.modal>

