<?php

use App\Modules\Shipping\Http\Controllers\ShippingEstimateController;
use Illuminate\Support\Facades\Route;

Route::get('/shipping/estimate', ShippingEstimateController::class)->name('shipping.estimate');
