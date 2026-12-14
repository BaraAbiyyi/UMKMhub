<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Modules\Catalog\Http\Requests\IndexStockRequest;
use App\Modules\Catalog\Http\Requests\UpdateStockRequest;
use App\Modules\Catalog\Http\Resources\StockResource;
use App\Modules\Catalog\Models\Stock;
use App\Modules\Catalog\Services\StockService;
use App\Services\StoreService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MyStoreStockController extends Controller
{
    public function __construct(
        private StockService $service,
        private StoreService $storeService,
    ) {}

    public function index(IndexStockRequest $request, Store $store): AnonymousResourceCollection
    {
        $this->storeService->authorizeOwner($request->user(), $store);

        return StockResource::collection($this->service->listForStore($store, $request->validated()));
    }

    public function update(UpdateStockRequest $request, Store $store, Stock $stock): StockResource
    {
        $this->storeService->authorizeOwner($request->user(), $store);
        $this->service->ensureBelongsToStore($stock, $store);

        return new StockResource($this->service->updateStock($stock, $request->validated()));
    }
}
