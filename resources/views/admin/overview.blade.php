{{-- Vuexy app-user-list.html statistics cards. --}}
<div id="admin-summary" data-url="{{ route('api.v1.admin.overview') }}" aria-busy="true">
    <div data-summary-state="loading" class="row g-6 mb-6 placeholder-glow" role="status">@foreach(range(1,4) as $placeholder)<div class="col-sm-6 col-xl-3"><div class="card"><div class="card-body"><span class="placeholder col-8 py-6" aria-hidden="true"></span></div></div></div>@endforeach<span class="visually-hidden">Memuat data…</span></div>
    <div data-summary-state="error" class="alert alert-danger" role="alert" hidden><p data-summary-error>Data belum dapat dimuat.</p><button class="btn btn-primary" type="button" data-summary-retry>Coba lagi</button></div>
    <div data-summary-state="empty" class="alert alert-secondary" role="status" hidden>Belum ada data master</div>
    <div data-summary-state="ready" hidden><div class="row g-6 mb-6">
        @foreach (['drivers' => ['Driver', 'user', 'primary'], 'users' => ['User', 'users', 'info'], 'vehicles' => ['Kendaraan', 'car', 'warning'], 'locations' => ['Lokasi', 'map-pin', 'success']] as $key => [$label, $icon, $tone])
        <div class="col-sm-6 col-xl-3"><div class="card"><div class="card-body"><div class="d-flex align-items-start justify-content-between"><div class="content-left"><span class="text-heading">{{ $label }}</span><div class="d-flex align-items-center my-1"><h4 class="mb-0 me-2" data-summary-value="{{ $key }}"></h4></div></div><div class="avatar"><span class="avatar-initial rounded bg-label-{{ $tone }}"><i class="icon-base ti tabler-{{ $icon }} icon-26px" aria-hidden="true"></i></span></div></div></div></div></div>
        @endforeach
    </div></div>
</div>
<div class="card"><div class="card-body"><div class="d-flex align-items-center flex-wrap gap-4"><div class="avatar avatar-lg"><span class="avatar-initial rounded bg-label-primary">{{ $profile['initials'] }}</span></div><div class="flex-grow-1"><h5 class="mb-1">{{ $profile['name'] }}</h5><span class="text-body-secondary">{{ $profile['nik'] }} · {{ $profile['role'] }}</span></div><a class="btn btn-primary" href="{{ route('admin.workspace', ['role' => $role, 'section' => 'account']) }}">Akun saya</a></div></div></div>
