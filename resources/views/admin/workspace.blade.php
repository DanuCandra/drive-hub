<x-admin.layout :role="$role" :section="$section" :page="$page" :navigation="$navigation" :profile="$profile" :date="$date">
    @if ($section === 'overview')
        <section class="card" aria-labelledby="workspace-status">
            <div class="card-body d-flex align-items-center gap-4">
                <div class="avatar"><span class="avatar-initial rounded bg-label-primary"><i class="icon-base ti {{ $role === 'security' ? 'tabler-clock' : 'tabler-dashboard' }}" aria-hidden="true"></i></span></div>
                <div>
                    <h2 id="workspace-status" class="h5 mb-1">{{ $role === 'security' ? 'Clock Out belum tersedia' : 'Selamat datang, '.$profile['name'] }}</h2>
                    <p class="mb-0 text-body-secondary">{{ $role === 'security' ? 'Daftar Driver akan tampil di sini setelah layanan terhubung.' : 'Ringkasan absensi belum tersedia.' }}</p>
                </div>
            </div>
        </section>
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
    @elseif ($section === 'settings')
        @include('admin.smtp-settings')
    @elseif ($section === 'report-schedules')
        @include('admin.report-schedules')
    @else
        @include('admin.account')
    @endif
</x-admin.layout>
