<?php

use App\Http\Controllers\Api\V1\AccountProfileController;
use App\Http\Controllers\Api\V1\AdminAccountController;
use App\Http\Controllers\Api\V1\AdminAttendanceController;
use App\Http\Controllers\Api\V1\AdminAttendanceCorrectionController;
use App\Http\Controllers\Api\V1\AdminAttendanceDetailController;
use App\Http\Controllers\Api\V1\AdminAttendanceReportController;
use App\Http\Controllers\Api\V1\AdminAttendanceReviewController;
use App\Http\Controllers\Api\V1\AdminBoardingExceptionController;
use App\Http\Controllers\Api\V1\AdminEarlyAttendanceController;
use App\Http\Controllers\Api\V1\AdminOverviewController;
use App\Http\Controllers\Api\V1\ApiStatusController;
use App\Http\Controllers\Api\V1\AuthSessionController;
use App\Http\Controllers\Api\V1\ClockInController;
use App\Http\Controllers\Api\V1\ClockOutController;
use App\Http\Controllers\Api\V1\DepartureDriveInController;
use App\Http\Controllers\Api\V1\DepartureOptionsController;
use App\Http\Controllers\Api\V1\DriverMasterController;
use App\Http\Controllers\Api\V1\DriverNoteController;
use App\Http\Controllers\Api\V1\LocationCheckController;
use App\Http\Controllers\Api\V1\LocationController;
use App\Http\Controllers\Api\V1\MasterDataController;
use App\Http\Controllers\Api\V1\PassengerMasterController;
use App\Http\Controllers\Api\V1\PassengerStandardController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\PortalHistoryController;
use App\Http\Controllers\Api\V1\PortalOverviewController;
use App\Http\Controllers\Api\V1\ReturnDriveInController;
use App\Http\Controllers\Api\V1\ReturnOptionsController;
use App\Http\Controllers\Api\V1\RolePermissionController;
use App\Http\Controllers\Api\V1\UserBoardingController;
use App\Http\Controllers\Api\V1\UserDropoffController;
use App\Http\Controllers\Api\V1\VehicleController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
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
    Route::prefix('admin/attendance')->name('admin.attendance.')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->group(function (): void {
        Route::get('drivers', [AdminAttendanceController::class, 'drivers'])->name('drivers');
        Route::get('/', [AdminAttendanceController::class, 'index'])->name('index');
        Route::get('{attendance}', AdminAttendanceDetailController::class)->whereNumber('attendance')->name('show');
        Route::post('{attendance}/reviews', [AdminAttendanceReviewController::class, 'store'])->whereNumber('attendance')->middleware('throttle:30,1')->name('reviews.store');
        Route::post('{attendance}/corrections', [AdminAttendanceCorrectionController::class, 'store'])->whereNumber('attendance')->middleware('throttle:30,1')->name('corrections.store');
        Route::post('{attendance}/early-review', [AdminEarlyAttendanceController::class, 'store'])->whereNumber('attendance')->middleware('throttle:30,1')->name('early-review.store');
        Route::post('{attendance}/boarding-exception', [AdminBoardingExceptionController::class, 'store'])->whereNumber('attendance')->middleware('throttle:30,1')->name('boarding-exception.store');
    });
    Route::get('admin/overview', AdminOverviewController::class)
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->name('admin.overview');
    Route::get('admin/reports/attendance/{period}', AdminAttendanceReportController::class)
        ->whereIn('period', ['daily', 'monthly'])
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->name('admin.reports.attendance');
    Route::get('admin/reports/attendance/detail/{attendance}', [AdminAttendanceReportController::class, 'show'])
        ->whereNumber('attendance')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->name('admin.reports.attendance.show');
    Route::get('status', ApiStatusController::class)->name('status');
    Route::post('portal/sessions/{session}/notes', DriverNoteController::class)
        ->whereNumber('session')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:driver', 'throttle:30,1'])->name('portal.sessions.notes');
    Route::post('portal/services/{service}/drop-off', UserDropoffController::class)
        ->whereNumber('service')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:user', 'throttle:30,1'])->name('portal.services.drop-off');
    Route::post('portal/services/{service}/board', UserBoardingController::class)
        ->whereNumber('service')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:user', 'throttle:30,1'])->name('portal.services.board');
    Route::get('portal/return/options', ReturnOptionsController::class)
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:driver'])->name('portal.return.options');
    Route::post('portal/return/drive-in', ReturnDriveInController::class)
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:driver', 'throttle:30,1'])->name('portal.return.drive-in');
    Route::get('portal/departure/options', DepartureOptionsController::class)
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:driver'])->name('portal.departure.options');
    Route::post('portal/departure/drive-in', DepartureDriveInController::class)
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:driver', 'throttle:30,1'])->name('portal.departure.drive-in');
    Route::post('portal/sessions/{session}/clock-out', ClockOutController::class)
        ->whereNumber('session')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:driver', 'throttle:30,1'])->name('portal.clock-out');
    Route::post('portal/clock-in', ClockInController::class)
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:driver', 'throttle:30,1'])->name('portal.clock-in');
    Route::post('portal/early-clock-in', [ClockInController::class, 'early'])
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:driver', 'throttle:30,1'])->name('portal.early-clock-in');
    Route::post('portal/location-check', LocationCheckController::class)
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:driver', 'throttle:30,1'])->name('portal.location-check');
    Route::get('portal/overview', PortalOverviewController::class)
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:driver,user'])->name('portal.overview');
    Route::get('portal/history', PortalHistoryController::class)
        ->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:driver,user'])->name('portal.history');
    Route::prefix('attendance')->middleware(['web', 'auth:web', 'account.active', 'auth.session'])->group(function (): void {
        Route::any('{legacy?}', function (): never {
            abort(410, 'Alur absensi lama tidak tersedia. Muat ulang aplikasi.');
        })->where('legacy', '.*');
    });
    Route::prefix('master')->name('master.')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->group(function (): void {
        $entities = ['standards'];
        Route::get('{entity}', [MasterDataController::class, 'index'])->whereIn('entity', $entities)->name('index');
        Route::get('{entity}/{record}', [MasterDataController::class, 'show'])->whereIn('entity', $entities)->whereNumber('record')->name('show');
        Route::post('{entity}', [MasterDataController::class, 'store'])->whereIn('entity', $entities)->name('store');
        Route::put('{entity}/{record}', [MasterDataController::class, 'update'])->whereIn('entity', $entities)->whereNumber('record')->name('update');
    });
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
