<?php

use App\Http\Controllers\Api\V1\AccountProfileController;
use App\Http\Controllers\Api\V1\AdminAccountController;
use App\Http\Controllers\Api\V1\AdminAttendanceController;
use App\Http\Controllers\Api\V1\AdminAttendanceCorrectionController;
use App\Http\Controllers\Api\V1\AdminAttendanceDetailController;
use App\Http\Controllers\Api\V1\AdminAttendanceReportController;
use App\Http\Controllers\Api\V1\AdminAttendanceReviewController;
use App\Http\Controllers\Api\V1\AdminOverviewController;
use App\Http\Controllers\Api\V1\ApiStatusController;
use App\Http\Controllers\Api\V1\AuthSessionController;
use App\Http\Controllers\Api\V1\DriverMasterController;
use App\Http\Controllers\Api\V1\LocationController;
use App\Http\Controllers\Api\V1\PassengerMasterController;
use App\Http\Controllers\Api\V1\PassengerStandardController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\ReportScheduleController;
use App\Http\Controllers\Api\V1\RolePermissionController;
use App\Http\Controllers\Api\V1\SmtpSettingsController;
use App\Http\Controllers\Api\V1\VehicleController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    $retiredAttendance = static function (): never {
        abort(410, 'Alur absensi lama tidak tersedia. Muat ulang aplikasi.');
    };

    Route::prefix('admin/settings/smtp')->name('admin.smtp.')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:it'])->group(function (): void {
        Route::get('/', [SmtpSettingsController::class, 'show'])->name('show');
        Route::put('/', [SmtpSettingsController::class, 'update'])->middleware('throttle:20,1')->name('update');
        Route::post('test', [SmtpSettingsController::class, 'test'])->middleware('throttle:6,1')->name('test');
    });
    Route::prefix('admin/settings/report-schedules')->name('admin.report-schedules.')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->group(function (): void {
        Route::get('/', [ReportScheduleController::class, 'index'])->name('index');
        Route::put('{frequency}', [ReportScheduleController::class, 'update'])->whereIn('frequency', ['daily', 'monthly'])->middleware('throttle:20,1')->name('update');
        Route::get('deliveries', [ReportScheduleController::class, 'deliveries'])->name('deliveries');
        Route::post('{frequency}/test', [ReportScheduleController::class, 'sendTest'])->whereIn('frequency', ['daily', 'monthly'])->middleware('throttle:5,1,report-test')->name('test');
    });
    Route::prefix('master/drivers')->name('drivers.')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->group(function (): void {
        Route::get('options/{type}', [DriverMasterController::class, 'options'])->whereIn('type', ['accounts', 'vehicles'])->name('options');
        Route::get('/', [DriverMasterController::class, 'index'])->name('index');
        Route::post('/', [DriverMasterController::class, 'store'])->name('store');
        Route::get('{driver}', [DriverMasterController::class, 'show'])->whereNumber('driver')->name('show');
        Route::put('{driver}', [DriverMasterController::class, 'update'])->whereNumber('driver')->name('update');
        Route::delete('{driver}', [DriverMasterController::class, 'destroy'])->whereNumber('driver')->name('destroy');
    });
    Route::prefix('master/passengers')->name('passengers.')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->group(function (): void {
        Route::get('{passenger}/standards', [PassengerStandardController::class, 'show'])->whereNumber('passenger')->name('standards.show');
        Route::put('{passenger}/standards', [PassengerStandardController::class, 'update'])->whereNumber('passenger')->name('standards.update');
        Route::get('options/{type}', [PassengerMasterController::class, 'options'])->whereIn('type', ['accounts', 'drivers', 'mess'])->name('options');
        Route::get('/', [PassengerMasterController::class, 'index'])->name('index');
        Route::post('/', [PassengerMasterController::class, 'store'])->name('store');
        Route::get('{passenger}', [PassengerMasterController::class, 'show'])->whereNumber('passenger')->name('show');
        Route::put('{passenger}', [PassengerMasterController::class, 'update'])->whereNumber('passenger')->name('update');
        Route::delete('{passenger}', [PassengerMasterController::class, 'destroy'])->whereNumber('passenger')->name('destroy');
    });
    Route::prefix('master/vehicles')->name('vehicles.')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->group(function (): void {
        Route::get('/', [VehicleController::class, 'index'])->name('index');
        Route::post('/', [VehicleController::class, 'store'])->name('store');
        Route::get('/{vehicle}', [VehicleController::class, 'show'])->whereNumber('vehicle')->name('show');
        Route::put('/{vehicle}', [VehicleController::class, 'update'])->whereNumber('vehicle')->name('update');
        Route::delete('/{vehicle}', [VehicleController::class, 'destroy'])->whereNumber('vehicle')->name('destroy');
    });
    Route::prefix('master/locations')->name('locations.')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->group(function (): void {
        Route::get('/', [LocationController::class, 'index'])->name('index');
        Route::post('/', [LocationController::class, 'store'])->name('store');
        Route::get('/{location}', [LocationController::class, 'show'])->whereNumber('location')->name('show');
        Route::put('/{location}', [LocationController::class, 'update'])->whereNumber('location')->name('update');
        Route::delete('/{location}', [LocationController::class, 'destroy'])->whereNumber('location')->name('destroy');
    });
    Route::prefix('admin/permissions/ga')->name('permissions.')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->group(function (): void {
        Route::get('/', [RolePermissionController::class, 'show'])->name('show');
        Route::put('/', [RolePermissionController::class, 'update'])->name('update');
    });
    Route::prefix('master/accounts')->name('accounts.')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->group(function (): void {
        Route::get('/', [AdminAccountController::class, 'index'])->name('index');
        Route::post('/', [AdminAccountController::class, 'store'])->name('store');
        Route::get('/{account}', [AdminAccountController::class, 'show'])->whereNumber('account')->name('show');
        Route::put('/{account}', [AdminAccountController::class, 'update'])->whereNumber('account')->name('update');
        Route::delete('/{account}', [AdminAccountController::class, 'destroy'])->whereNumber('account')->name('destroy');
    });
    Route::prefix('admin/attendance')->name('admin.attendance.')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->group(function () use ($retiredAttendance): void {
        Route::get('drivers', [AdminAttendanceController::class, 'drivers'])->name('drivers');
        Route::get('/', [AdminAttendanceController::class, 'index'])->name('index');
        Route::get('{attendance}', AdminAttendanceDetailController::class)->whereNumber('attendance')->name('show');
        Route::post('{attendance}/reviews', [AdminAttendanceReviewController::class, 'store'])->whereNumber('attendance')->middleware('throttle:30,1')->name('reviews.store');
        Route::post('{attendance}/corrections', [AdminAttendanceCorrectionController::class, 'store'])->whereNumber('attendance')->middleware('throttle:30,1')->name('corrections.store');
        Route::post('{attendance}/early-review', $retiredAttendance)->whereNumber('attendance')->middleware('throttle:30,1')->name('early-review.store');
        Route::post('{attendance}/boarding-exception', $retiredAttendance)->whereNumber('attendance')->middleware('throttle:30,1')->name('boarding-exception.store');
    });
    Route::get('admin/overview', AdminOverviewController::class)
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->name('admin.overview');
    Route::get('admin/reports/attendance/{period}', AdminAttendanceReportController::class)
        ->whereIn('period', ['daily', 'monthly'])
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->name('admin.reports.attendance');
    Route::get('admin/reports/attendance/{period}/export', [AdminAttendanceReportController::class, 'export'])
        ->whereIn('period', ['daily', 'monthly'])
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it', 'throttle:10,1'])->name('admin.reports.attendance.export');
    Route::get('admin/reports/attendance/detail/{attendance}', [AdminAttendanceReportController::class, 'show'])
        ->whereNumber('attendance')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->name('admin.reports.attendance.show');
    Route::get('status', ApiStatusController::class)->name('status');
    Route::any('portal/{legacy}', $retiredAttendance)
        ->where('legacy', '.*')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:driver,user']);
    Route::any('attendance/{legacy?}', $retiredAttendance)
        ->where('legacy', '.*')->middleware(['web', 'auth:web', 'account.active', 'auth.session']);
    Route::prefix('auth')->name('auth.')->middleware('web')->group(function (): void {
        Route::get('csrf-cookie', [AuthSessionController::class, 'csrf'])->name('csrf');
        Route::post('login', [AuthSessionController::class, 'store'])->middleware('throttle:drivehub-login')->name('login');
        Route::post('logout', [AuthSessionController::class, 'destroy'])->name('logout');
        Route::middleware(['auth:web', 'account.active', 'auth.session'])->group(function (): void {
            Route::get('me', [AuthSessionController::class, 'show'])->name('me');
            Route::get('profile', AccountProfileController::class)->name('profile');
            Route::patch('password', PasswordController::class)->middleware('throttle:drivehub-password')->name('password');
        });
    });
});
