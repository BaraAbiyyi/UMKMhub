<?php

namespace App\Modules\Shipping\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Shipping\Contracts\ShippingEstimator;
use App\Modules\Shipping\Http\Requests\EstimateShippingRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class ShippingEstimateController extends Controller
{
    /**
     * Menghitung estimasi ongkos kirim dan tanggal pengiriman dengan kalender hari libur nasional.
     */
    public function __invoke(EstimateShippingRequest $request, ShippingEstimator $service): JsonResponse
    {
        $validated = $request->validated();
        $orderDate = isset($validated['order_date'])
            ? Carbon::createFromFormat('Y-m-d', $validated['order_date'])
            : null;

        $estimate = $service->estimate($validated['city'] ?? null, $orderDate);

        return response()->json(['data' => $estimate->toArray()]);
    }
}
