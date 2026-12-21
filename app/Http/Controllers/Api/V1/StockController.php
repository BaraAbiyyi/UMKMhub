<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Http\Requests\IndexStockRequest;
use App\Modules\Catalog\Http\Requests\UpdateStockRequest;
use App\Modules\Catalog\Http\Resources\StockResource;
use App\Modules\Catalog\Models\Stock;
use App\Modules\Catalog\Services\StockService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockController extends Controller
{
    public function __construct(private StockService $service) {}

    public function index(IndexStockRequest $request): AnonymousResourceCollection
    {
        $stocks = $this->service->list($request->validated());

        return StockResource::collection($stocks);
    }

    public function update(UpdateStockRequest $request, Stock $stock): StockResource
    {
        $updated = $this->service->updateStock($stock, $request->validated());

        return new StockResource($updated);
    }
}
