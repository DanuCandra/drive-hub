@props(['columns', 'empty' => 'Belum ada data', 'icon' => 'inbox', 'caption' => null])
<div {{ $attributes->merge(['class' => 'table-responsive text-nowrap']) }} tabindex="0" role="region" aria-label="{{ $caption ?? 'Daftar data' }}">
    <table class="table mb-0">
        @if ($caption)<caption class="visually-hidden">{{ $caption }}</caption>@endif
        <thead><tr>@foreach ($columns as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
        <tbody>
            @if ($slot->isEmpty())
                <tr><td colspan="{{ count($columns) }}"><x-admin.state :title="$empty" :icon="$icon" /></td></tr>
            @else
                {{ $slot }}
            @endif
        </tbody>
    </table>
</div>
