@props(['headingId', 'title'])

<section {{ $attributes->class(['card', 'd-none']) }} data-attendance-map-panel hidden aria-labelledby="{{ $headingId }}" aria-busy="false">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h2 id="{{ $headingId }}" class="card-title h5 mb-0">{{ $title }}</h2>
        <small class="text-body-secondary d-none" data-map-zoom-hint hidden>Scroll di peta untuk zoom</small>
    </div>
    <div class="card-body pt-0">
        <div class="placeholder-glow d-none" data-map-loading role="status" hidden>
            <span class="visually-hidden">Memuat peta</span>
            <span class="placeholder col-12 py-6" aria-hidden="true"></span>
        </div>
        <p class="text-body-secondary mb-0 d-none" data-map-empty hidden>Belum ada koordinat yang tercatat.</p>
        <div class="leaflet-map rounded d-none" data-attendance-map role="region" aria-label="Peta titik absensi" hidden></div>
        <div class="alert alert-warning d-none mt-3 mb-0" data-map-error role="alert" hidden>
            <span>Peta belum dapat dimuat sepenuhnya.</span>
            <button class="btn btn-sm btn-label-warning ms-2" data-map-retry type="button">Coba lagi</button>
        </div>
    </div>
</section>
