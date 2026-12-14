<?php

namespace App\Modules\Order\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Event publik modul Order: hanya membawa data primitif (bukan Model Eloquent)
 * agar siap dikirim melalui queue/message broker pada Minggu 12, serta hanya
 * dipancarkan setelah DB::transaction() berhasil commit.
 */
final class OrderStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $orderId,
        public readonly string $orderCode,
        public readonly int $buyerId,
        public readonly int $storeId,
        public readonly string $previousStatus,
        public readonly string $newStatus,
        public readonly string $occurredAt,
    ) {}
}
