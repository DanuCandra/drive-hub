@props(['name' => 'dashboard'])
@php
    $icons = [
        'dashboard' => 'smart-home', 'route' => 'route', 'clock' => 'clock',
        'users' => 'users', 'user' => 'user', 'car' => 'car',
        'sliders' => 'adjustments-horizontal', 'chart' => 'chart-bar', 'shield' => 'shield-check',
        'activity' => 'list-details', 'settings' => 'settings', 'menu' => 'menu-2',
        'panel' => 'layout-sidebar-left-collapse', 'chevron' => 'chevron-right', 'down' => 'chevron-down',
        'arrow' => 'arrow-right', 'search' => 'search', 'close' => 'x',
        'calendar' => 'calendar', 'inbox' => 'inbox', 'check' => 'check', 'location' => 'map-pin',
        'alert' => 'alert-triangle', 'refresh' => 'refresh',
        'key' => 'key', 'database' => 'database', 'file-export' => 'file-export', 'mail' => 'mail',
    ];
@endphp
<i {{ $attributes->merge(['class' => 'icon-base ti tabler-'.($icons[$name] ?? 'smart-home')]) }} aria-hidden="true"></i>
