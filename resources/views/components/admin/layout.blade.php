@props(['role', 'section', 'page', 'navigation', 'profile', 'date'])
<!DOCTYPE html>
<html lang="id" class="layout-navbar-fixed layout-menu-fixed layout-compact" dir="ltr" data-skin="default" data-template="ast-drivehub-admin" data-bs-theme="light">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#183153">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="robots" content="noindex, nofollow">
        <title>{{ $page['group'] === 'audit' ? 'Audit Log · '.$page['label'] : $page['label'] }} · DriveHub</title>
        <link rel="icon" href="{{ asset('favicon.svg') }}?v=ast-original-logo-large" type="image/svg+xml">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Public+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500;1,600;1,700&display=swap" rel="stylesheet">
        @vite('resources/js/admin.js')
    </head>
    <body class="admin-app">
        <a class="visually-hidden-focusable btn btn-primary position-fixed top-0 start-0" href="#main-content">Lewati ke konten</a>
        <div class="layout-wrapper layout-content-navbar">
            <div class="layout-container">
                <aside id="layout-menu" class="layout-menu menu-vertical menu" data-bs-theme="dark" aria-label="Navigasi utama">
                    <div class="app-brand demo">
                        <a class="app-brand-link" href="{{ route('admin.workspace', ['role' => $role]) }}" aria-label="DriveHub, beranda">
                            <span class="app-brand-logo demo ast-brand-mark" aria-hidden="true"></span>
                            <span class="app-brand-text demo menu-text fw-bold ms-3">DriveHub</span>
                        </a>
                        <a href="#" class="layout-menu-toggle menu-link text-large ms-auto" data-sidebar-toggle aria-label="Perkecil menu" aria-controls="layout-menu" aria-expanded="true">
                            <i class="icon-base ti menu-toggle-icon d-none d-xl-block" aria-hidden="true"></i>
                            <i class="icon-base ti tabler-x d-block d-xl-none" aria-hidden="true"></i>
                        </a>
                    </div>
                    <div class="menu-inner-shadow"></div>
                    <ul class="menu-inner py-1">
                        @foreach (['workspace' => null, 'operational' => 'Operasional', 'master' => 'Master Data', 'report' => null, 'system' => 'Sistem', 'audit' => 'Audit Log', 'configuration' => 'Pengaturan', 'personal' => null] as $group => $label)
                            @php($items = $navigation->where('group', $group))
                            @if ($items->isNotEmpty())
                                @if ($group === 'audit' && $navigation->where('group', 'system')->isEmpty())
                                    <li class="menu-header small"><span class="menu-header-text">Sistem</span></li>
                                @endif
                                @if (in_array($group, ['master', 'audit', 'configuration'], true))
                                    @php($dropdownIcon = match ($group) { 'master' => 'tabler-database', 'audit' => 'tabler-list-details', default => 'tabler-settings' })
                                    <li class="menu-item @if ($page['group'] === $group) active open @endif">
                                        <a href="#" class="menu-link menu-toggle" aria-expanded="{{ $page['group'] === $group ? 'true' : 'false' }}"><i class="menu-icon icon-base ti {{ $dropdownIcon }}" aria-hidden="true"></i><div>{{ $label }}</div></a>
                                        <ul class="menu-sub">
                                            @foreach ($items as $key => $item)
                                                <li class="menu-item @if (! $item['enabled']) disabled @elseif ($section === $key) active @endif">
                                                    @if ($item['enabled'])
                                                        <a class="menu-link" href="{{ route('admin.workspace', ['role' => $role, 'section' => $key]) }}" @if ($section === $key) aria-current="page" @endif><div>{{ $item['label'] }}</div></a>
                                                    @else
                                                        <span class="menu-link" aria-disabled="true" title="Belum tersedia"><div>{{ $item['label'] }}</div></span>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </li>
                                @else
                                    @if ($label)<li class="menu-header small"><span class="menu-header-text">{{ $label }}</span></li>@endif
                                    @foreach ($items as $key => $item)
                                        <li class="menu-item @if (! $item['enabled']) disabled @elseif ($section === $key) active @endif">
                                            @if ($item['enabled'])
                                                <a class="menu-link" href="{{ route('admin.workspace', ['role' => $role, 'section' => $key === 'overview' ? null : $key]) }}" @if ($section === $key) aria-current="page" @endif><x-admin.icon :name="$item['icon']" class="menu-icon icon-base ti" /><div>{{ $item['label'] }}</div></a>
                                            @else
                                                <span class="menu-link" aria-disabled="true" title="Belum tersedia"><x-admin.icon :name="$item['icon']" class="menu-icon icon-base ti" /><div>{{ $item['label'] }}</div></span>
                                            @endif
                                        </li>
                                    @endforeach
                                @endif
                            @endif
                        @endforeach
                    </ul>
                </aside>
                <div class="menu-mobile-toggler d-xl-none rounded-1">
                    <a href="#" class="layout-menu-toggle menu-link text-large text-bg-secondary p-2 rounded-1" aria-label="Buka menu"><i class="ti tabler-menu icon-base" aria-hidden="true"></i><i class="ti tabler-chevron-right icon-base" aria-hidden="true"></i></a>
                </div>
                <div class="layout-page">
                    <nav class="layout-navbar container-xxl navbar-detached navbar navbar-expand-xl align-items-center bg-navbar-theme" id="layout-navbar" aria-label="Navigasi dashboard">
                        <div class="layout-menu-toggle navbar-nav align-items-xl-center me-3 me-xl-0 d-xl-none">
                            <a class="nav-item nav-link px-0 me-xl-6" href="#" aria-label="Buka menu"><i class="icon-base ti tabler-menu-2 icon-md" aria-hidden="true"></i></a>
                        </div>
                        <div class="navbar-nav-right d-flex align-items-center justify-content-end" id="navbar-collapse">
                            <div class="navbar-nav align-items-center">
                                <a class="nav-item nav-link search-toggler d-flex align-items-center px-0" href="javascript:void(0);"><span class="d-inline-block text-body-secondary fw-normal" id="autocomplete"></span></a>
                            </div>
                            <ul class="navbar-nav flex-row align-items-center ms-auto">
                                @include('admin.navbar-tools', ['role' => $role, 'navigation' => $navigation])
                                <li class="nav-item navbar-dropdown dropdown-user dropdown">
                                    <a class="nav-link dropdown-toggle hide-arrow p-0" href="#" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu akun {{ $profile['name'] }}"><div class="avatar"><span class="avatar-initial rounded-circle bg-label-primary">{{ $profile['initials'] }}</span></div></a>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><div class="dropdown-item"><div class="d-flex"><div class="flex-shrink-0 me-3"><div class="avatar"><span class="avatar-initial rounded-circle bg-label-primary">{{ $profile['initials'] }}</span></div></div><div class="flex-grow-1"><h6 class="mb-0">{{ $profile['name'] }}</h6><small class="text-body-secondary">{{ $profile['role'] }}</small></div></div></div></li>
                                        <li><div class="dropdown-divider my-1 mx-n2"></div></li>
                                        <li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#admin-profile"><i class="icon-base ti tabler-user icon-md me-3" aria-hidden="true"></i><span>Profil akun</span></button></li>
                                        <li><a class="dropdown-item" href="{{ route('admin.workspace', ['role' => $role, 'section' => 'account']) }}"><i class="icon-base ti tabler-settings icon-md me-3" aria-hidden="true"></i><span>Akun saya</span></a></li>
                                        <li><div class="dropdown-divider my-1 mx-n2"></div></li>
                                        <li><div class="d-grid px-2 pt-2 pb-1"><form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn btn-sm btn-primary d-flex align-items-center justify-content-between w-100" type="submit"><span>Keluar</span><i class="icon-base ti tabler-logout icon-16px" aria-hidden="true"></i></button></form></div></li>
                                    </ul>
                                </li>
                            </ul>
                        </div>
                    </nav>
                    <div class="content-wrapper">
                        <main id="main-content" class="container-xxl flex-grow-1 container-p-y" tabindex="-1">
                            <div id="admin-load-error" class="alert alert-danger" role="alert" hidden>Komponen gagal dimuat. <a href="{{ url()->current() }}" class="alert-link">Muat ulang</a></div>
                            @if ($section !== 'overview')
                            <nav aria-label="Breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ route('admin.workspace', ['role' => $role]) }}">Dashboard {{ $profile['role'] }}</a></li>@if ($page['group'] === 'audit')<li class="breadcrumb-item"><a href="{{ route('admin.workspace', ['role' => $role, 'section' => 'audit']) }}">Audit Log</a></li>@endif<li class="breadcrumb-item active" aria-current="page">{{ $page['label'] }}</li></ol></nav>
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-4 mb-6"><h1 class="h4 mb-0">{{ $page['label'] }}</h1>@isset($actions)<div>{{ $actions }}</div>@endisset</div>
                            @else
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-4 mb-6"><h1 class="h4 mb-0">{{ $page['label'] }}</h1><span class="text-body-secondary">{{ $date }}</span></div>
                            @endif
                            {{ $slot }}
                        </main>
                        <footer class="content-footer footer bg-footer-theme"><div class="container-xxl"><div class="footer-container d-flex align-items-center justify-content-between py-4 flex-md-row flex-column"><div class="text-body">© {{ now('Asia/Jakarta')->year }} PT AST Indonesia</div><span class="text-body-secondary">Dashboard {{ $profile['role'] }}</span></div></div></footer>
                        <div class="content-backdrop fade"></div>
                    </div>
                </div>
            </div>
            <div class="layout-overlay layout-menu-toggle"></div>
            <div class="drag-target"></div>
        </div>
        <template id="admin-search-data">
            @foreach ($navigation->where('enabled', true) as $key => $item)
                <a data-search-label="{{ mb_strtolower($item['label']) }}" data-search-group="{{ $item['group'] }}" href="{{ route('admin.workspace', ['role' => $role, 'section' => $key === 'overview' ? null : $key]) }}"><x-admin.icon :name="$item['icon']" /><span>{{ $item['label'] }}</span></a>
            @endforeach
        </template>
        <x-admin.modal id="admin-profile" title="Profil akun">
            <div class="d-flex align-items-center gap-4 mb-6"><div class="avatar avatar-lg"><span class="avatar-initial rounded-circle bg-label-primary">{{ $profile['initials'] }}</span></div><div><h5 class="mb-1">{{ $profile['name'] }}</h5><x-admin.badge tone="navy">{{ $profile['role'] }}</x-admin.badge></div></div>
            <div class="row g-6"><div class="col-12"><x-admin.field id="profile-nik" label="NIK" :value="$profile['nik']" readonly /></div><div class="col-12"><x-admin.field id="profile-name" label="Nama" :value="$profile['name']" readonly /></div></div>
            <x-slot:footer><x-admin.button variant="secondary" data-bs-dismiss="modal">Tutup</x-admin.button></x-slot:footer>
        </x-admin.modal>
    </body>
</html>
