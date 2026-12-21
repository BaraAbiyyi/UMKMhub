<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Http\Requests\IndexProductRequest;
use App\Modules\Catalog\Http\Resources\ProductResource;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\ProductService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function __construct(private ProductService $service) {}

    public function index(IndexProductRequest $request): AnonymousResourceCollection
    {
        return ProductResource::collection($this->service->listPublic($request->validated()));
    }

    public function show(Product $product): ProductResource
    {
        abort_unless($product->is_active && $product->store?->isApproved(), 404);

        return new ProductResource($product->load(['category', 'store', 'stock']));
    }
}
