<x-admin.layout :role="$role" :section="$section" :page="$page" :navigation="$navigation" :profile="$profile" :date="$date">
    @if ($section === 'overview')
        @include('admin.overview')
    @elseif ($section === 'reports')
        @if (isset($reportDetailId))
            @include('admin.attendance-report-detail')
        @elseif (isset($monthlyReportDriver))
            @include('admin.attendance-report-monthly-detail')
        @else
            @include('admin.attendance-report')
        @endif
    @elseif ($section === 'attendance')
        @isset($attendanceDetailId)
            @include('admin.attendance-detail')
        @else
            @include('admin.attendance')
        @endisset
    @elseif ($section === 'accounts')
        @include('admin.accounts')
    @elseif ($section === 'access')
        @include('admin.permissions')
    @elseif ($section === 'vehicles')
        @include('admin.vehicles')
    @elseif ($section === 'locations')
        @isset($locationEditor)
            @include('admin.location-editor')
        @else
            @include('admin.locations')
        @endisset
    @elseif ($section === 'users')
        @isset($standardPassengerId)
            @include('admin.passenger-standards')
        @else
            @include('admin.passengers')
        @endisset
    @elseif ($section === 'drivers')
        @include('admin.drivers')
    @else
        @include('admin.account')
    @endif
</x-admin.layout>
