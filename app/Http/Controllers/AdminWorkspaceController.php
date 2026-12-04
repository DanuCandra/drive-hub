<?php

namespace App\Http\Controllers;

use App\AttendanceReport;
use App\Mail\AttendanceReportMail;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\MonthlyReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminWorkspaceController extends Controller
{
    public function __invoke(Request $request, string $role, string $section = 'overview'): Response|RedirectResponse
    {
        return $this->workspace($request, $role, $section);
    }

    /** @param array{locationEditor?:array{mode:string,id:?string},standardPassengerId?:string,attendanceDetailId?:string,reportDetailId?:string,monthlyReportDriver?:Driver} $extra */
    private function workspace(Request $request, string $role, string $section, array $extra = []): Response|RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->role === $role, 403, 'Akses tidak diizinkan.');
        $abilities = $role === 'ga'
            ? DB::table('role_permissions')->where('role', 'ga')->pluck('ability')->all()
            : [];
        $sections = collect($role === 'security' ? [
            'overview' => ['label' => 'Clock Out', 'icon' => 'clock', 'group' => 'workspace', 'enabled' => true],
            'account' => ['label' => 'Akun Saya', 'icon' => 'user', 'group' => 'personal', 'enabled' => true],
        ] : [
            'overview' => ['label' => 'Ringkasan', 'icon' => 'dashboard', 'group' => 'workspace', 'ability' => 'dashboard.view', 'enabled' => true],
            'services' => ['label' => 'Layanan Hari Ini', 'icon' => 'route', 'group' => 'operational', 'ability' => 'services.view'],
            'attendance' => ['label' => 'Absensi Driver', 'icon' => 'clock', 'group' => 'operational', 'ability' => 'attendance.view'],
            'accounts' => ['label' => 'Akun', 'icon' => 'users', 'group' => 'master', 'ability' => 'master.accounts.view', 'enabled' => true],
            'drivers' => ['label' => 'Driver', 'icon' => 'user', 'group' => 'master', 'ability' => 'master.drivers.view', 'enabled' => true],
            'users' => ['label' => 'User', 'icon' => 'users', 'group' => 'master', 'ability' => 'master.passengers.view'],
            'vehicles' => ['label' => 'Kendaraan', 'icon' => 'car', 'group' => 'master', 'ability' => 'master.vehicles.view', 'enabled' => true],
            'locations' => ['label' => 'Lokasi', 'icon' => 'location', 'group' => 'master', 'ability' => 'master.locations.view'],
            'reports' => ['label' => 'Laporan', 'icon' => 'chart', 'group' => 'report', 'ability' => 'reports.view'],
            'access' => ['label' => 'Role & Hak Akses', 'icon' => 'shield', 'group' => 'system', 'ability' => 'access.view', 'enabled' => true],
            'audit' => ['label' => 'Audit Log', 'icon' => 'activity', 'group' => 'system', 'ability' => 'audit.view'],
            'settings' => ['label' => 'Server SMTP', 'icon' => 'settings', 'group' => 'configuration', 'it_only' => true, 'enabled' => true],
            'report-schedules' => ['label' => 'Jadwal Email Laporan', 'icon' => 'calendar', 'group' => 'configuration', 'ability' => 'settings.view'],
            'account' => ['label' => 'Akun Saya', 'icon' => 'user', 'group' => 'personal', 'enabled' => true],
        ])->map(fn (array $item): array => $item + ['enabled' => false])
            ->filter(fn (array $item): bool => $role === 'it' || (! ($item['it_only'] ?? false)
                && (! isset($item['ability']) || in_array($item['ability'], $abilities, true))));

        if ($section === 'overview' && $role === 'ga' && ! $actor->can('dashboard.view')) {
            return redirect()->route('admin.workspace', ['role' => $role, 'section' => 'account']);
        }
        abort_unless($sections->has($section) && $sections->get($section)['enabled'], 404);
        $initials = Str::of($actor->name)->squish()->explode(' ')->filter()
            ->take(2)->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');

        return response()->view('admin.workspace', [
            ...$extra,
            'role' => $role,
            'section' => $section,
            'page' => array_replace($sections->get($section), match (true) {
                isset($extra['attendanceDetailId']) => ['label' => 'Detail absensi'],
                isset($extra['reportDetailId']) => ['label' => 'Detail laporan harian'],
                isset($extra['monthlyReportDriver']) => ['label' => 'Detail rekap bulanan'],
                default => [],
            }),
            'navigation' => $sections,
            'profile' => [
                'name' => $actor->name, 'initials' => $initials,
                'role' => strtoupper($actor->role), 'nik' => (string) $actor->nik,
            ],
            'date' => now('Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function createLocation(Request $request, string $role): Response|RedirectResponse
    {
        abort_unless($request->user()->role === $role && $request->user()->can('master.locations.create'), 403);

        return $this->workspace($request, $role, 'locations', ['locationEditor' => ['mode' => 'create', 'id' => null]]);
    }

    public function editLocation(Request $request, string $role, string $location): Response|RedirectResponse
    {
        abort_unless($request->user()->role === $role && $request->user()->can('master.locations.edit'), 403);
        Location::findOrFail($location);

        return $this->workspace($request, $role, 'locations', ['locationEditor' => ['mode' => 'edit', 'id' => $location]]);
    }

    public function showLocation(Request $request, string $role, string $location): Response|RedirectResponse
    {
        abort_unless($request->user()->role === $role && $request->user()->can('master.locations.view'), 403);
        Location::findOrFail($location);

        return $this->workspace($request, $role, 'locations', ['locationEditor' => ['mode' => 'view', 'id' => $location]]);
    }

    public function passengerStandards(Request $request, string $role, string $passenger): Response|RedirectResponse
    {
        abort_unless($request->user()->role === $role && $request->user()->can('master.passengers.view') && $request->user()->can('master.standards.view'), 403);
        Passenger::whereHas('user', fn (Builder $q): Builder => $q->where('role', 'user'))->findOrFail($passenger);

        return $this->workspace($request, $role, 'users', ['standardPassengerId' => $passenger]);
    }

    public function attendanceDetail(Request $request, string $role, string $attendance): Response|RedirectResponse
    {
        abort_unless($request->user()->role === $role && $request->user()->can('attendance.view'), 403);
        abort_unless(DB::table('work_sessions')->where('id', $attendance)->exists(), 404);

        return $this->workspace($request, $role, 'attendance', ['attendanceDetailId' => $attendance]);
    }

    public function reportDetail(Request $request, string $role, string $attendance): Response|RedirectResponse
    {
        abort_unless($request->user()->role === $role && $request->user()->can('reports.view'), 403);
        abort_unless(DB::table('work_sessions')->where('id', $attendance)->whereIn('status', ['open', 'completed'])->exists(), 404);

        return $this->workspace($request, $role, 'reports', ['reportDetailId' => $attendance]);
    }

    public function monthlyReportDetail(Request $request, string $role, string $driver): Response|RedirectResponse
    {
        abort_unless($request->user()->role === $role && $request->user()->can('reports.view'), 403);
        $monthlyReportDriver = Driver::with('user:id,name,nik')->findOrFail($driver);

        return $this->workspace($request, $role, 'reports', ['monthlyReportDriver' => $monthlyReportDriver]);
    }

    public function dailyEmailPreview(Request $request, string $role, AttendanceReport $report): Response
    {
        $user = $request->user();
        abort_unless($user->role === $role && $user->can('settings.view') && $user->can('reports.view'), 403);
        $date = now('Asia/Jakarta')->subDay()->toDateString();
        $email = new AttendanceReportMail($date, $report->dailySummary($date), $report->filename('daily', $date, $date));

        return response($email->render())->header('Cache-Control', 'no-store, private');
    }

    public function monthlyEmailWorkbook(Request $request, string $role, AttendanceReport $report): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user->role === $role && $user->can('settings.view') && $user->can('reports.view') && $user->can('reports.export'), 403);
        $schedule = DB::table('report_schedules')->where('code', 'MONTHLY')->first();
        [$from, $to] = MonthlyReportPeriod::range(CarbonImmutable::now($schedule->timezone ?? 'Asia/Jakarta'), $schedule);
        $file = $report->monthlyWorkbook($from, $to);

        return response()->download($file['path'], $file['filename'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ])->deleteFileAfterSend(true);
    }

    public function legacy(Request $request, ?string $path = null): RedirectResponse
    {
        return redirect()->route('admin.workspace', [
            'role' => $request->user()->role,
            'section' => $path === 'account' ? 'account' : null,
        ]);
    }
}
