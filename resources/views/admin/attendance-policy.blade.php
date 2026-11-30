@can('settings.view')
<x-admin.modal id="admin-return-policy" title="Batas selisih" data-url="{{ route('api.v1.admin.return-policy.show') }}">
    <div data-policy-state="loading" class="placeholder-glow" role="status"><div class="placeholder col-12 py-4 mb-4" aria-hidden="true"></div><div class="placeholder col-12 py-4" aria-hidden="true"></div><span class="visually-hidden">Memuat batas selisih…</span></div>
    <div data-policy-state="error" class="alert alert-danger d-none" role="alert" hidden><p id="return-policy-load-error"></p><button type="button" class="btn btn-label-danger" id="return-policy-retry">Coba lagi</button></div>
    <form id="return-policy-form" class="d-none" data-policy-state="ready" hidden>
        <p class="text-body-secondary">Tandai jika selisih melebihi batas. Berlaku untuk data lama dan baru.</p>
        @foreach(['late'=>'Lebih lambat'] as $field=>$label)
        <div class="mb-4"><label class="form-label" for="return-policy-{{ $field }}">{{ $label }}</label><div class="input-group"><input class="form-control" id="return-policy-{{ $field }}" type="number" min="0" max="2147483647" step="1" placeholder="Belum diatur"><span class="input-group-text">menit</span></div></div>
        @endforeach
        <div id="return-policy-save-error" class="alert alert-danger d-none" role="alert" hidden></div>
        <button type="button" id="return-policy-reload" class="btn btn-outline-secondary d-none" hidden>Muat ulang</button>
    </form>
    <x-slot:footer><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Tutup</button><button type="submit" class="btn btn-primary d-none" id="return-policy-save" form="return-policy-form" hidden>Simpan</button></x-slot:footer>
</x-admin.modal>
@endcan
