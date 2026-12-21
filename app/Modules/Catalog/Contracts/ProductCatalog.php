<?php

namespace App\Modules\Catalog\Contracts;

use App\Modules\Catalog\Data\ProductSummary;

/**
 * API publik modul Catalog. Modul lain (mis. Order) wajib bergantung pada kontrak ini,
 * bukan mengimpor Model Product/Stock atau mengakses tabelnya secara langsung.
 */
interface ProductCatalog
{
    public function find(int $productId): ?ProductSummary;

    /**
     * Mengambil ringkasan banyak produk sekaligus dalam satu query (mencegah N+1).
     *
     * @param  list<int>  $productIds
     * @return array<int, ProductSummary>
     */
    public function findMany(array $productIds): array;

    public function isPurchasable(int $productId): bool;

    /**
     * Mengunci baris stok (lockForUpdate), memeriksa ketersediaan, mengurangi stok,
     * dan menaikkan versi OCC dalam transaksi aktif pemanggil.
     */
    public function reserveStock(int $productId, int $quantity): ProductSummary;

    /**
     * Mengembalikan stok produk (mis. saat pembayaran gagal atau pesanan dibatalkan).
     */
    public function restoreStock(int $productId, int $quantity): void;
}
