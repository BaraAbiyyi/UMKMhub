<?php

namespace App\Modules\Catalog\Contracts;

/**
 * Port Dependency Inversion milik modul Catalog untuk memeriksa apakah produk
 * masih dirujuk oleh pesanan sebelum dihapus, tanpa menciptakan ketergantungan
 * balik dari Catalog ke modul Order.
 */
interface ProductUsageChecker
{
    public function hasOrderReferences(int $productId): bool;
}
