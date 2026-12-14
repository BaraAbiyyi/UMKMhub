<?php

use App\Modules\Catalog\Http\Controllers\CategoryController;
use App\Modules\Catalog\Http\Controllers\MyStoreProductController;
use App\Modules\Catalog\Http\Controllers\MyStoreStockController;
use App\Modules\Catalog\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

// KATEGORI
Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('/categories/{category}', [CategoryController::class, 'show'])->name('categories.show');
Route::middleware(['auth:sanctum', 'role:superadmin', 'can:manage-categories', 'abilities:categories:write'])->group(function () {
    Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
});

// KATALOG PRODUK PUBLIK
Route::get('/products', [ProductController::class, 'index'])->name('products.index');
Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');

// PRODUK & STOK TOKO SENDIRI (umkm_admin)
Route::middleware(['auth:sanctum', 'role:umkm_admin'])->group(function () {
    Route::middleware('abilities:stores:read')->group(function () {
        Route::get('/my-stores/{store}/products', [MyStoreProductController::class, 'index'])->name('my-stores.products.index');
        Route::get('/my-stores/{store}/stocks', [MyStoreStockController::class, 'index'])->name('my-stores.stocks.index');
    });

    Route::middleware('abilities:products:write')->group(function () {
        Route::post('/my-stores/{store}/products', [MyStoreProductController::class, 'store'])->name('my-stores.products.store');
        Route::put('/my-stores/{store}/products/{product}', [MyStoreProductController::class, 'update'])->name('my-stores.products.update');
        Route::delete('/my-stores/{store}/products/{product}', [MyStoreProductController::class, 'destroy'])->name('my-stores.products.destroy');
    });

    Route::patch('/my-stores/{store}/stocks/{stock}', [MyStoreStockController::class, 'update'])
        ->middleware('abilities:stocks:write')
        ->name('my-stores.stocks.update');
});
