<?php

use Illuminate\Support\Facades\Route;
use Modules\Magazijn\Http\Controllers\GuestController;
use Modules\Magazijn\Http\Middleware\RequireSession;

// MAG-12 S4: the public part of guest mode — session cookie + XSRF (api group, stateful origin) but NO auth
// and NO access middleware (RouteServiceProvider). Prefix api/v1/magazijn. Each limit has its own name.
Route::get('guest', [GuestController::class, 'status'])->middleware('throttle:60,1,magazijn-guest-status')->name('status');
Route::get('guest/users', [GuestController::class, 'users'])->middleware('throttle:30,1,magazijn-guest-users')->name('users');
Route::post('guest/login', [GuestController::class, 'login'])->middleware([RequireSession::class, 'throttle:10,1,magazijn-guest-login'])->name('login');
Route::post('guest/logout', [GuestController::class, 'logout'])->middleware([RequireSession::class, 'throttle:30,1,magazijn-guest-logout'])->name('logout');
