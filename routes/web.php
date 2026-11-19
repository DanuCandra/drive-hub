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
    Route::view('/driver/{path?}', 'app')->where('path', '.*')->name('driver');
    Route::view('/user/{path?}', 'app')->where('path', '.*')->name('user-portal');
    Route::view('/review/{path?}', 'app')->where('path', '.*')->name('review-portal');
});
