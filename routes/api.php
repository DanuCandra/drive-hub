<?php

use App\Http\Controllers\Api\V1\ApiStatusController;
use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuthSessionController;
use App\Http\Controllers\Api\V1\DriverContextController;
use App\Http\Controllers\Api\V1\MasterDataController;
use App\Http\Controllers\Api\V1\PasswordController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('status', ApiStatusController::class)->name('status');
    Route::prefix('attendance')->name('attendance.')->middleware(['web', 'auth:web', 'account.active', 'auth.session'])->group(function (): void {
        Route::get('driver-context', DriverContextController::class)->name('driver-context');
        Route::get('sessions', [AttendanceController::class, 'index'])->name('sessions.index');
        Route::get('sessions/{session}', [AttendanceController::class, 'show'])->whereNumber('session')->name('sessions.show');
        Route::post('sessions', [AttendanceController::class, 'store'])->name('sessions.store');
        Route::put('sessions/{session}/services/{phase}', [AttendanceController::class, 'selectService'])->whereNumber('session')->whereIn('phase', ['departure', 'return'])->name('services.select');
        Route::get('services', [AttendanceController::class, 'services'])->name('services.index');
        Route::get('services/{service}', [AttendanceController::class, 'service'])->whereNumber('service')->name('services.show');
        Route::post('services/{service}/confirm', [AttendanceController::class, 'confirm'])->whereNumber('service')->name('services.confirm');
        Route::post('sessions/{session}/notes', [AttendanceController::class, 'addNote'])->whereNumber('session')->name('notes.store');
        Route::post('sessions/{session}/revisions', [AttendanceController::class, 'revise'])->whereNumber('session')->name('revisions.store');
        Route::post('sessions/{session}/reviews', [AttendanceController::class, 'review'])->whereNumber('session')->name('reviews.store');
    });
    Route::prefix('master')->name('master.')->middleware(['web', 'auth:web', 'account.active', 'auth.session', 'role:ga,it'])->group(function (): void {
        $entities = ['accounts', 'drivers', 'passengers', 'vehicles', 'standards'];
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
            Route::patch('password', PasswordController::class)->middleware('throttle:drivehub-password')->name('password');
        });
    });
});
