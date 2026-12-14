<?php

use App\Modules\Order\Http\Controllers\CartController;
use App\Modules\Order\Http\Controllers\MyStoreOrderController;
use App\Modules\Order\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

// KERANJANG & PESANAN PEMBELI (customer)
Route::middleware(['auth:sanctum', 'role:customer'])->group(function () {
    Route::middleware('abilities:cart:write')->group(function () {
        Route::get('/cart', [CartController::class, 'show'])->name('cart.show');
        Route::post('/cart/items', [CartController::class, 'store'])->name('cart.items.store');
        Route::patch('/cart/items/{cartItem}', [CartController::class, 'update'])->name('cart.items.update');
        Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])->name('cart.items.destroy');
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

// DETAIL PESANAN: pembeli, pemilik toko, atau superadmin
Route::middleware(['auth:sanctum', 'abilities:orders:read'])->group(function () {
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
});

// PESANAN MASUK TOKO (umkm_admin)
Route::middleware(['auth:sanctum', 'role:umkm_admin'])->group(function () {
    Route::get('/my-stores/{store}/orders', [MyStoreOrderController::class, 'index'])
        ->middleware('abilities:orders:read')
        ->name('my-stores.orders.index');
    Route::patch('/my-stores/{store}/orders/{order}/status', [MyStoreOrderController::class, 'updateStatus'])
        ->middleware('abilities:orders:write')
        ->name('my-stores.orders.status');
});
