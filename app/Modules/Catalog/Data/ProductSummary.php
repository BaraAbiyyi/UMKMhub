<?php

namespace App\Modules\Catalog\Data;

/**
 * Data Transfer Object: salinan data produk + stok + toko yang aman dibagikan lintas modul.
 */
final readonly class ProductSummary
{
    public function __construct(
        public int $id,
        public int $storeId,
        public ?int $categoryId,
        public string $name,
        public int $price,
        public ?string $imageUrl,
        public bool $isActive,
        public bool $storeApproved,
        public int $stockQuantity,
        public int $stockVersion,
        public ?string $storeName = null,
        public ?string $storeSlug = null,
    ) {}
}
