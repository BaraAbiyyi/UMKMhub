<?php

namespace App\Modules\Order\Providers;

use App\Modules\Catalog\Contracts\ProductUsageChecker;
use App\Modules\Order\Models\CartItem;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Policies\CartItemPolicy;
use App\Modules\Order\Policies\OrderPolicy;
use App\Modules\Order\Services\EloquentProductUsageChecker;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class OrderServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Mengikat port DIP milik modul Catalog agar arah ketergantungan tetap satu arah: Order -> Catalog.
        $this->app->singleton(ProductUsageChecker::class, EloquentProductUsageChecker::class);
    }

    public function boot(): void
    {
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(CartItem::class, CartItemPolicy::class);

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if (! $this->app->routesAreCached()) {
            Route::middleware(['api', 'throttle:api'])
                ->prefix('api/v1')
                ->name('v1.')
                ->group(__DIR__.'/../routes/api.php');
        }
    }
}
