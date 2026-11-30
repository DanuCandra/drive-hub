{{-- Vuexy sticky form and native input groups. --}}
<section id="admin-user-standards" data-url="{{ route('api.v1.passengers.standards.show',['passenger'=>$standardPassengerId]) }}" aria-busy="true">
    <div data-standard-state="loading" class="card p-6 placeholder-glow" role="status">@foreach(range(1,4) as $row)<div class="placeholder col-12 py-6 mb-4" aria-hidden="true"></div>@endforeach<span class="visually-hidden">Memuat standar waktu...</span></div>
    <div data-standard-state="error" class="alert alert-danger d-none" role="alert" hidden><p id="standard-load-error"></p><button class="btn btn-primary" id="standard-retry" type="button">Coba lagi</button></div>
    <form class="card d-none" id="standard-form" data-standard-state="ready" hidden novalidate>
        <div class="card-header sticky-element bg-label-secondary d-flex align-items-center justify-content-between flex-wrap gap-4"><h5 class="mb-0">Standar waktu</h5><div class="d-flex gap-3"><a class="btn btn-outline-primary" href="{{ route('admin.workspace',['role'=>$role,'section'=>'users']) }}"><i class="icon-base ti tabler-arrow-left icon-18px me-2" aria-hidden="true"></i>Kembali</a><button class="btn btn-outline-secondary d-none" id="standard-reset" type="button" disabled hidden>Batal</button><button class="btn btn-primary d-none" id="standard-save" type="submit" disabled hidden>Simpan</button></div></div>
        <div class="card-body pt-6">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-4 mb-6"><div><h5 id="standard-user" class="mb-1"></h5><span id="standard-user-info" class="text-body-secondary"></span></div><span class="badge bg-label-warning d-none" id="standard-dirty" role="status" hidden>Belum disimpan</span></div>
            <div class="alert alert-success d-none" id="standard-success" role="status" hidden>Standar waktu disimpan.</div>
            <div class="alert alert-danger d-none" id="standard-error" role="alert" hidden><p id="standard-error-text" class="mb-0"></p><button class="btn btn-label-danger mt-3 d-none" id="standard-reload" type="button" hidden>Muat ulang</button></div>
            <div id="standard-ast" class="row g-6 d-none" hidden>
                <div class="col-md-6">
                    <label class="form-label" for="standard-outbound">AST → User</label>
                    <div class="input-group">
                        <input class="form-control" type="number" id="standard-outbound" data-standard-field="outbound_minutes" min="0" max="2147483647" step="1" placeholder="Belum diatur">
                        <span class="input-group-text">menit</span>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="standard-return">User → AST</label>
                    <div class="input-group">
                        <input class="form-control" type="number" id="standard-return" data-standard-field="return_minutes" min="0" max="2147483647" step="1" placeholder="Belum diatur">
                        <span class="input-group-text">menit</span>
                    </div>
                </div>
            </div>
            <div id="standard-mess" class="alert alert-info mb-0 d-none" hidden>Kendaraan berada di MESS. Tidak memerlukan durasi perjalanan AST.</div>
        </div>
    </form>
</section>
