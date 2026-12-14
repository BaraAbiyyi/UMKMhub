<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Modules\Catalog\Http\Requests\IndexProductRequest;
use App\Modules\Catalog\Http\Requests\StoreMyProductRequest;
use App\Modules\Catalog\Http\Requests\UpdateMyProductRequest;
use App\Modules\Catalog\Http\Resources\ProductResource;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\ProductService;
use App\Services\StoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class MyStoreProductController extends Controller
{
    public function __construct(
        private ProductService $service,
        private StoreService $storeService,
    ) {}

    public function index(IndexProductRequest $request, Store $store): AnonymousResourceCollection
    {
        $this->storeService->authorizeOwner($request->user(), $store);

        return ProductResource::collection($this->service->listForStore($store, $request->validated()));
    }

    public function store(StoreMyProductRequest $request, Store $store): JsonResponse
    {
        $this->storeService->authorizeOwner($request->user(), $store);

        $product = $this->service->createForStore($store, $request->validated());

        return (new ProductResource($product))
            ->response()
            ->setStatusCode(201)
            ->header('Location', route('v1.products.show', $product));
    }

    public function update(UpdateMyProductRequest $request, Store $store, Product $product): ProductResource
    {
        $this->storeService->authorizeOwner($request->user(), $store);
        $this->service->ensureBelongsToStore($product, $store);
        Gate::authorize('update', $product);

        return new ProductResource($this->service->update($product, $request->validated()));
    }

    public function destroy(Request $request, Store $store, Product $product): Response
    {
        $this->storeService->authorizeOwner($request->user(), $store);
        $this->service->ensureBelongsToStore($product, $store);
        Gate::authorize('delete', $product);

        $this->service->delete($product);

        return response()->noContent();
    }
}
