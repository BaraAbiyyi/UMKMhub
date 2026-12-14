<?php

use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\Admin\StatController;
use App\Http\Controllers\Api\V1\Admin\StoreApplicationController as AdminStoreApplicationController;
use App\Http\Controllers\Api\V1\Admin\StoreController as AdminStoreController;
use App\Http\Controllers\Api\V1\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CartController;
use App\Http\Controllers\Api\V1\MyStoreController;
use App\Http\Controllers\Api\V1\MyStoreOrderController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PublicStoreController;
use App\Http\Controllers\Api\V1\StoreApplicationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ROUTES REST API V1 (UMKMhub)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('v1.')->middleware('throttle:api')->group(function () {

    // 1. AUTHENTICATION & USER PROFILE
    Route::post('/auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:register')
        ->name('auth.register');
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('/me', [AuthController::class, 'me'])->name('auth.me');
    });

    // 2. PENDAFTARAN UMKM (publik) & PROFIL TOKO MILIK SENDIRI
    Route::post('/store-applications', [StoreApplicationController::class, 'store'])
        ->middleware('throttle:store-applications')
        ->name('store-applications.store');

    Route::middleware(['auth:sanctum', 'role:umkm_admin'])->group(function () {
        Route::middleware('abilities:stores:read')->group(function () {
            Route::get('/my-stores', [MyStoreController::class, 'index'])->name('my-stores.index');
            Route::get('/my-stores/{store}', [MyStoreController::class, 'show'])->name('my-stores.show');
            Route::get('/my-stores/{store}/stats', [MyStoreController::class, 'stats'])->name('my-stores.stats');
        });

        Route::put('/my-stores/{store}', [MyStoreController::class, 'update'])
            ->middleware('abilities:stores:write')
            ->name('my-stores.update');

        // Pesanan masuk toko
        Route::get('/my-stores/{store}/orders', [MyStoreOrderController::class, 'index'])
            ->middleware('abilities:orders:read')
            ->name('my-stores.orders.index');
        Route::patch('/my-stores/{store}/orders/{order}/status', [MyStoreOrderController::class, 'updateStatus'])
            ->middleware('abilities:orders:write')
            ->name('my-stores.orders.status');
    });

    // 3. TOKO PUBLIK
    Route::get('/stores', [PublicStoreController::class, 'index'])->name('stores.index');
    Route::get('/stores/{store:slug}', [PublicStoreController::class, 'show'])->name('stores.show');
    Route::get('/stores/{store:slug}/products', [PublicStoreController::class, 'products'])->name('stores.products');

    // 4 & 5. KATEGORI, KATALOG PRODUK, STOK & ESTIMASI PENGIRIMAN
    // Terdaftar di modul Catalog (app/Modules/Catalog/routes/api.php)
    // dan modul Shipping (app/Modules/Shipping/routes/api.php).

    // 6. KERANJANG, ALAMAT, PESANAN, PEMBAYARAN SIMULASI (User)
    Route::middleware(['auth:sanctum', 'role:customer'])->group(function () {
        Route::middleware('abilities:cart:write')->group(function () {
            Route::get('/cart', [CartController::class, 'show'])->name('cart.show');
            Route::post('/cart/items', [CartController::class, 'store'])->name('cart.items.store');
            Route::patch('/cart/items/{cartItem}', [CartController::class, 'update'])->name('cart.items.update');
            Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])->name('cart.items.destroy');
        });

        Route::middleware('abilities:addresses:write')->group(function () {
            Route::get('/addresses', [AddressController::class, 'index'])->name('addresses.index');
            Route::post('/addresses', [AddressController::class, 'store'])->name('addresses.store');
            Route::put('/addresses/{address}', [AddressController::class, 'update'])->name('addresses.update');
            Route::delete('/addresses/{address}', [AddressController::class, 'destroy'])->name('addresses.destroy');
        });

        Route::get('/orders', [OrderController::class, 'index'])
            ->middleware('abilities:orders:read')
            ->name('orders.index');

        Route::middleware('abilities:orders:write')->group(function () {
            Route::post('/orders/checkout', [OrderController::class, 'checkout'])
                ->middleware('throttle:checkout')
                ->name('orders.checkout');
            Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
            Route::post('/orders/{order}/simulate-payment', [OrderController::class, 'simulatePayment'])->name('orders.simulate-payment');
        });
    });

    // Detail pesanan: pembeli, pemilik toko, atau superadmin
    Route::middleware(['auth:sanctum', 'abilities:orders:read'])->group(function () {
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    });

    // 7. SUPERADMIN
    Route::middleware(['auth:sanctum', 'role:superadmin', 'can:manage-platform', 'abilities:admin:manage'])
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {
            Route::get('/store-applications', [AdminStoreApplicationController::class, 'index'])->name('store-applications.index');
            Route::post('/stores/{store}/approve', [AdminStoreController::class, 'approve'])->name('stores.approve');
            Route::post('/stores/{store}/reject', [AdminStoreController::class, 'reject'])->name('stores.reject');
            Route::post('/stores/{store}/suspend', [AdminStoreController::class, 'suspend'])->name('stores.suspend');
            Route::post('/stores/{store}/activate', [AdminStoreController::class, 'activate'])->name('stores.activate');
            Route::get('/stores', [AdminStoreController::class, 'index'])->name('stores.index');
            Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
            Route::get('/stats', [StatController::class, 'index'])->name('stats.index');
        });
});
