<?php

namespace App\Modules\Shipping\Providers;

use App\Modules\Shipping\Contracts\ShippingEstimator;
use App\Modules\Shipping\Services\ShippingEstimateService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ShippingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ShippingEstimator::class, ShippingEstimateService::class);
    }

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware(['api', 'throttle:api'])
                ->prefix('api/v1')
                ->name('v1.')
                ->group(__DIR__.'/../routes/api.php');
        }
    }
}
