<section id="security-clock-out" data-actor-id="{{ auth()->id() }}" data-list-url="{{ route('api.v1.admin.security.clock-out.show') }}" data-save-url="{{ route('api.v1.admin.security.clock-out.store') }}" aria-label="Antrean Clock Out">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-6">
        <div class="input-group input-group-merge w-auto">
            <span class="input-group-text"><i class="icon-base ti tabler-search" aria-hidden="true"></i></span>
            <label class="visually-hidden" for="security-queue-search">Cari Driver atau pelat</label>
            <input class="form-control" type="search" id="security-queue-search" placeholder="Cari Driver atau pelat" autocomplete="off">
        </div>
        <button class="btn btn-label-secondary" type="button" data-refresh>
            <i class="icon-base ti tabler-refresh icon-xs me-2" aria-hidden="true"></i>Perbarui
        </button>
    </div>

    <div class="alert alert-warning d-none" data-sync-pending hidden>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div role="status">
                <span class="fw-medium d-block" data-sync-label>Menunggu sinkronisasi</span>
                <span class="small" data-sync-message>Clock Out</span>
            </div>
            <button class="btn btn-sm btn-label-warning" type="button" data-sync-retry>Kirim ulang</button>
        </div>
    </div>

    <div class="row g-6" data-state="loading" role="status">
        <span class="visually-hidden">Memuat antrean Clock Out</span>
        @foreach (range(1, 3) as $card)
            <div class="col-sm-6 col-lg-4" aria-hidden="true"><div class="card h-100"><div class="card-body placeholder-glow">
                <span class="placeholder col-6 mb-4"></span><span class="placeholder col-8 mb-4"></span><span class="placeholder col-5 mb-4"></span><span class="placeholder btn col-12"></span>
            </div></div></div>
        @endforeach
    </div>
    <div class="alert alert-danger d-none" data-state="error" role="alert" hidden>
        <p class="mb-3" data-load-error></p>
        <button class="btn btn-sm btn-label-danger" type="button" data-refresh>Coba lagi</button>
    </div>
    <div class="card d-none" data-state="empty" role="status" hidden>
        <div class="card-body d-flex align-items-center gap-4">
            <div class="avatar"><span class="avatar-initial rounded bg-label-secondary"><i class="icon-base ti tabler-clock" aria-hidden="true"></i></span></div>
            <p class="mb-0" data-empty-text>Belum ada Driver menunggu Clock Out.</p>
        </div>
    </div>
    <div class="d-none" data-state="ready" hidden>
        <div class="alert alert-warning d-none" data-location-empty role="status" hidden>Lokasi AST belum diatur.</div>
        <div class="row g-6" data-queue></div>
    </div>
</section>

<template id="security-queue-card">
    <div class="col-sm-6 col-lg-4">
        <article class="card h-100">
            <div class="card-body d-flex flex-column">
                <div class="d-flex align-items-center gap-3 mb-4">
                    <div class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-primary"><i class="icon-base ti tabler-car" aria-hidden="true"></i></span></div>
                    <div>
                        <h2 class="card-title h5 mb-1" data-driver></h2>
                        <p class="text-body-secondary mb-0" data-vehicle></p>
                    </div>
                </div>
                <p class="small text-body-secondary mb-4">Menunggu sejak <time data-assigned-at></time></p>
                <button class="btn btn-primary w-100 mt-auto" type="button" data-assignment>
                    <i class="icon-base ti tabler-clock-check icon-xs me-2" aria-hidden="true"></i>Clock Out
                </button>
            </div>
        </article>
    </div>
</template>

<x-admin.modal id="security-clock-out-modal" title="Clock Out Driver">
    <form id="security-clock-out-form" novalidate>
        <h3 class="h6 mb-1" data-modal-driver></h3>
        <p class="text-body-secondary mb-5" data-modal-vehicle></p>
        <label class="form-label" for="security-clock-out-location">Lokasi AST</label>
        <select class="form-select" id="security-clock-out-location" name="location_id" aria-describedby="security-location-error" required></select>
        <div class="invalid-feedback" id="security-location-error" role="alert"></div>
    </form>
    <x-slot:footer>
        <button class="btn btn-label-secondary" type="button" data-bs-dismiss="modal">Batal</button>
        <button class="btn btn-primary" type="submit" form="security-clock-out-form" disabled>
            <span class="spinner-border spinner-border-sm me-2 d-none" aria-hidden="true" hidden></span><span data-submit-label>Clock Out</span>
        </button>
    </x-slot:footer>
</x-admin.modal>
