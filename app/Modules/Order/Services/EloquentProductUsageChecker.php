<?php

namespace App\Modules\Order\Services;

use App\Modules\Catalog\Contracts\ProductUsageChecker;
use App\Modules\Order\Models\OrderItem;

/**
 * Implementasi port ProductUsageChecker milik Catalog yang disediakan oleh modul Order.
 * Dengan Dependency Inversion ini, arah ketergantungan tetap satu arah: Order -> Catalog.
 */
final class EloquentProductUsageChecker implements ProductUsageChecker
{
    public function hasOrderReferences(int $productId): bool
    {
        return OrderItem::query()->where('product_id', $productId)->exists();
    }
}
