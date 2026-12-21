<?php

namespace App\Modules\Catalog\Providers;

use App\Modules\Catalog\Contracts\ProductCatalog;
use App\Modules\Catalog\Contracts\ProductUsageChecker;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Policies\ProductPolicy;
use App\Modules\Catalog\Services\EloquentProductCatalog;
use App\Modules\Catalog\Services\NullProductUsageChecker;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ProductCatalog::class, EloquentProductCatalog::class);
        $this->app->bindIf(ProductUsageChecker::class, NullProductUsageChecker::class);
    }

    public function boot(): void
    {
        Gate::policy(Product::class, ProductPolicy::class);

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if (! $this->app->routesAreCached()) {
            Route::middleware(['api', 'throttle:api'])
                ->prefix('api/v1')
                ->name('v1.')
                ->group(__DIR__.'/../routes/api.php');
        }
    }
}
