<?php

namespace App\Modules\Notification\Listeners;

use App\Modules\Order\Events\OrderStatusChanged;
use Illuminate\Support\Facades\Log;

/**
 * Listener notifikasi perubahan status pesanan pada modul Notification.
 * Hanya membaca properti primitif event OrderStatusChanged tanpa menyentuh
 * Model Eloquent modul Order, sehingga siap dipindah ke queue pada Minggu 12.
 */
final class RecordOrderStatusNotification
{
    public function handle(OrderStatusChanged $event): void
    {
        Log::info('Order status notification recorded', [
            'order_id' => $event->orderId,
            'order_code' => $event->orderCode,
            'buyer_id' => $event->buyerId,
            'store_id' => $event->storeId,
            'previous_status' => $event->previousStatus,
            'new_status' => $event->newStatus,
            'occurred_at' => $event->occurredAt,
        ]);
    }
}
