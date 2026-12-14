<?php

namespace App\Modules\Catalog\Services;

use App\Exceptions\StockConflictException;
use App\Modules\Catalog\Contracts\ProductCatalog;
use App\Modules\Catalog\Data\ProductSummary;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Stock;

final class EloquentProductCatalog implements ProductCatalog
{
    public function find(int $productId): ?ProductSummary
    {
        $product = Product::query()
            ->with(['store', 'stock'])
            ->find($productId);

        return $product === null ? null : $this->toSummary($product, $product->stock);
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, ProductSummary>
     */
    public function findMany(array $productIds): array
    {
        $uniqueIds = array_values(array_unique($productIds));
        if ($uniqueIds === []) {
            return [];
        }

        $products = Product::query()
            ->with(['store', 'stock'])
            ->whereIn('id', $uniqueIds)
            ->get();

        $summaries = [];
        foreach ($products as $product) {
            $summaries[$product->id] = $this->toSummary($product, $product->stock);
        }

        return $summaries;
    }

    public function isPurchasable(int $productId): bool
    {
        $summary = $this->find($productId);

        return $summary !== null
            && $summary->isActive
            && $summary->storeApproved
            && $summary->stockQuantity > 0;
    }

    public function reserveStock(int $productId, int $quantity): ProductSummary
    {
        $product = Product::query()->with('store')->findOrFail($productId);
        $stock = Stock::query()
            ->where('product_id', $product->id)
            ->lockForUpdate()
            ->first();

        if (! $stock || $stock->quantity < $quantity) {
            throw new StockConflictException(
                "Stok tidak mencukupi untuk produk: {$product->name}",
                'INSUFFICIENT_STOCK',
            );
        }

        $stock->decrement('quantity', $quantity);
        $stock->increment('version');
        $stock->refresh();

        return $this->toSummary($product, $stock);
    }

    public function restoreStock(int $productId, int $quantity): void
    {
        $stock = Stock::query()
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->first();

        if ($stock) {
            $stock->increment('quantity', $quantity);
            $stock->increment('version');
        }
    }

    private function toSummary(Product $product, ?Stock $stock): ProductSummary
    {
        return new ProductSummary(
            id: $product->id,
            storeId: (int) $product->store_id,
            categoryId: $product->category_id !== null ? (int) $product->category_id : null,
            name: $product->name,
            price: (int) $product->price,
            imageUrl: $product->image_url,
            isActive: (bool) $product->is_active,
            storeApproved: (bool) ($product->store?->isApproved() ?? false),
            stockQuantity: (int) ($stock?->quantity ?? 0),
            stockVersion: (int) ($stock?->version ?? 0),
            storeName: $product->store?->name,
            storeSlug: $product->store?->slug,
        );
    }
}
