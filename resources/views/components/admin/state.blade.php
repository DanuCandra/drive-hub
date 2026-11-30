@props(['state' => 'empty', 'title' => 'Belum ada data', 'icon' => 'inbox'])
@if ($state === 'loading')
    <div {{ $attributes->merge(['class' => 'p-6 placeholder-glow']) }} role="status" aria-label="Memuat data">
        <span class="placeholder col-12 mb-3"></span>
        <span class="placeholder col-9 mb-3"></span>
        <span class="placeholder col-6"></span>
        <span class="visually-hidden">Memuat data…</span>
    </div>
@elseif ($state === 'error')
    <div {{ $attributes->merge(['class' => 'alert alert-danger d-flex align-items-center gap-3 m-6']) }} role="alert">
        <x-admin.icon name="alert" /><div>{{ $title }}{{ $slot }}</div>
    </div>
@else
    <div {{ $attributes->merge(['class' => 'text-center text-body-secondary py-12 px-6']) }}>
        <x-admin.icon :name="$icon" class="icon-base ti icon-xl mb-4" />
        <p class="mb-0">{{ $title }}</p>
        @if (! $slot->isEmpty())<div class="mt-4">{{ $slot }}</div>@endif
    </div>
@endif
