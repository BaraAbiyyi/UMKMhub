<?php

namespace App\Modules\Shipping\Contracts;

use App\Modules\Shipping\Data\ShippingEstimate;
use Illuminate\Support\Carbon;

/**
 * API publik modul Shipping untuk menghitung estimasi ongkir dan tanggal kirim.
 */
interface ShippingEstimator
{
    public function estimate(?string $city = null, ?Carbon $orderDate = null): ShippingEstimate;
}
