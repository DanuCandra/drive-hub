<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::withoutMiddleware([
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
])->group(function (): void {
    Route::view('/', 'app')->name('home');
    Route::view('/login', 'app')->name('login');
});

Route::middleware(['auth:web', 'account.active', 'auth.session'])->group(function (): void {
    Route::view('/driver/{path?}', 'app')->middleware('role:driver')->where('path', '.*')->name('driver');
    Route::view('/user/{path?}', 'app')->middleware('role:user')->where('path', '.*')->name('user-portal');
    Route::view('/review/{path?}', 'app')->middleware('role:ga,it')->where('path', '.*')->name('review-portal');
});
