<?php

namespace Modules\Magazijn\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'Magazijn';

    public function map(): void
    {
        // KNX-77: /api/v1/magazijn, behind config('magazijn.middleware').
        Route::middleware(['api', ...config('magazijn.middleware')])
            ->prefix('api/v1/magazijn')
            ->name('api.magazijn.')
            ->group(module_path($this->name, '/routes/api.php'));

        // MAG-12: guest mode's public routes — the same prefix, session and XSRF, but no auth/access middleware.
        Route::middleware(['api'])
            ->prefix('api/v1/magazijn')
            ->name('api.magazijn.guest.')
            ->group(module_path($this->name, '/routes/guest.php'));
    }
}
