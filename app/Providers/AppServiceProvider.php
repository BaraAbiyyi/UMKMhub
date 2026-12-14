<?php

namespace App\Providers;

use App\Models\Address;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Store;
use App\Models\User;
use App\Modules\Catalog\Contracts\ProductUsageChecker;
use App\Policies\AddressPolicy;
use App\Policies\CartItemPolicy;
use App\Policies\OrderPolicy;
use App\Policies\StorePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ProductUsageChecker::class, fn (): ProductUsageChecker => new class implements ProductUsageChecker
        {
            public function hasOrderReferences(int $productId): bool
            {
                return OrderItem::query()->where('product_id', $productId)->exists();
            }
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // ---- Kebijakan Otorisasi Objek (Policy) ----
        Gate::policy(Store::class, StorePolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(Address::class, AddressPolicy::class);
        Gate::policy(CartItem::class, CartItemPolicy::class);

        // ---- Otorisasi Tingkat Fungsi (Gate) ----
        Gate::define('manage-categories', fn (User $user): bool => $user->isSuperadmin());
        Gate::define('manage-platform', fn (User $user): bool => $user->isSuperadmin());

        // ---- Rate Limiting (eksplisit karena grup api Laravel modern tanpa throttle bawaan) ----
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)
                ->by((string) ($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('login', function (Request $request) {
            $email = strtolower((string) $request->input('email'));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(10)->by('register:'.$request->ip());
        });

        RateLimiter::for('store-applications', function (Request $request) {
            return Limit::perMinute(5)->by('store-app:'.$request->ip());
        });

        RateLimiter::for('checkout', function (Request $request) {
            return Limit::perMinute(10)
                ->by('checkout:'.($request->user()?->id ?: $request->ip()));
        });

        // ---- Perlindungan Transport di Produksi ----
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
    }
}
