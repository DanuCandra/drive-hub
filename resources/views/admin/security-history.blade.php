<section class="card" id="security-history" data-url="{{ route('api.v1.admin.security.history') }}" aria-busy="true">
    <div class="card-header border-bottom">
        <form class="row g-4 align-items-end" data-history-filters>
            <div class="col-sm-5 col-lg-3">
                <label class="form-label" for="security-history-start">Tanggal mulai</label>
                <input class="form-control" id="security-history-start" name="start" type="date" value="{{ now('Asia/Jakarta')->startOfMonth()->toDateString() }}" required>
            </div>
            <div class="col-sm-5 col-lg-3">
                <label class="form-label" for="security-history-end">Tanggal akhir</label>
                <input class="form-control" id="security-history-end" name="end" type="date" value="{{ now('Asia/Jakarta')->endOfMonth()->toDateString() }}" min="{{ now('Asia/Jakarta')->startOfMonth()->toDateString() }}" required>
            </div>
            <div class="col-auto"><button class="btn btn-primary" type="submit">Tampilkan</button></div>
        </form>
    </div>
    <div class="p-6 placeholder-glow" data-history-loading role="status">
        <span class="visually-hidden">Memuat riwayat Clock Out</span>
        @foreach (range(1, 4) as $row)
            <div class="placeholder col-12 mb-4 py-3" aria-hidden="true"></div>
        @endforeach
    </div>
    <div class="alert alert-danger mx-6 mt-4 d-none" data-history-error role="alert" hidden>
        <p class="mb-3" data-history-error-message></p>
        <button class="btn btn-sm btn-label-danger" type="button" data-history-retry>Coba lagi</button>
    </div>
    <div class="card-datatable">
        <table class="table table-sm align-middle" id="security-history-table">
            <caption class="visually-hidden">Riwayat Clock Out yang dicatat oleh akun Security ini</caption>
            <thead class="border-top">
                <tr><th></th><th>Tanggal kerja</th><th>Driver</th><th>Kendaraan</th><th>Clock Out (WIB)</th><th>Lokasi</th></tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</section>
