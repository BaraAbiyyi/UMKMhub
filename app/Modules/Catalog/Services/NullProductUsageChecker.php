<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Contracts\ProductUsageChecker;

/**
 * Implementasi bawaan ketika modul Order belum/tidak dipasang di container yang sama.
 */
final class NullProductUsageChecker implements ProductUsageChecker
{
    public function hasOrderReferences(int $productId): bool
    {
        return false;
    }
}
