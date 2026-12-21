<?php

namespace App\Modules\Order\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\CartEmptyException;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Store;
use App\Models\User;
use App\Modules\Catalog\Contracts\ProductCatalog;
use App\Modules\Order\Events\OrderStatusChanged;
use App\Modules\Order\Models\Cart;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\Payment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class OrderService
{
    public function __construct(private ProductCatalog $catalog) {}

    /**
     * Checkout atomik: satu pesanan per toko, stok dipotong dengan row-level lock via kontrak ProductCatalog.
     *
     * @return Collection<int, Order>
     */
    public function checkout(User $user, int $addressId): Collection
    {
        return DB::transaction(function () use ($user, $addressId) {
            $cart = Cart::query()->where('user_id', $user->id)->with('items')->first();

            if (! $cart || $cart->items->isEmpty()) {
                throw new CartEmptyException;
            }

            $address = $user->addresses()->findOrFail($addressId);
            $addressSnapshot = [
                'recipient' => $address->recipient,
                'phone' => $address->phone,
                'address' => $address->address,
                'city' => $address->city,
            ];

            // Kelompokkan item keranjang per toko menggunakan kontrak ProductCatalog (bukan Model Product).
            $summaries = $this->catalog->findMany(
                $cart->items->pluck('product_id')->map(fn (mixed $id): int => (int) $id)->all()
            );
            $itemsByStore = $cart->items->groupBy(function ($item) use ($summaries): int {
                $summary = $summaries[(int) $item->product_id] ?? null;
                if ($summary === null) {
                    throw new NotFoundHttpException('Resource tidak ditemukan.');
                }

                return $summary->storeId;
            });
            $orders = new Collection;

            foreach ($itemsByStore as $storeId => $items) {
                $subtotal = 0;
                $preparedItems = [];

                foreach ($items as $cartItem) {
                    $productSummary = $this->catalog->reserveStock((int) $cartItem->product_id, (int) $cartItem->quantity);

                    $lineTotal = $productSummary->price * (int) $cartItem->quantity;
                    $subtotal += $lineTotal;
                    $preparedItems[] = [
                        'product_id' => $productSummary->id,
                        'product_name' => $productSummary->name,
                        'unit_price' => $productSummary->price,
                        'quantity' => (int) $cartItem->quantity,
                    ];
                }

                $shipping = (int) config('umkmhub.shipping_cost');

                $order = Order::create([
                    'user_id' => $user->id,
                    'store_id' => $storeId,
                    'status' => OrderStatus::PendingPayment,
                    'subtotal' => $subtotal,
                    'shipping_cost' => $shipping,
                    'total' => $subtotal + $shipping,
                    'shipping_address' => $addressSnapshot,
                    'expires_at' => now()->addMinutes((int) config('umkmhub.payment_expiry_minutes')),
                ]);

                foreach ($preparedItems as $item) {
                    $order->items()->create($item);
                }

                Payment::create([
                    'order_id' => $order->id,
                    'method' => 'simulation',
                    'status' => PaymentStatus::Pending,
                ]);

                $orders->push($order);
            }

            $cart->items()->delete();

            return $orders->load(['store', 'items', 'payment']);
        }, attempts: 3);
    }

    /**
     * Simulasi hasil pembayaran.
     */
    public function simulatePayment(Order $order, string $result): Order
    {
        return DB::transaction(function () use ($order, $result) {
            if ($order->status !== OrderStatus::PendingPayment) {
                throw new InvalidStatusTransitionException($order->status, match ($result) {
                    'success' => OrderStatus::Paid,
                    default => OrderStatus::Cancelled,
                });
            }

            $previousStatus = $order->status;

            $payment = $order->payment ?? Payment::create([
                'order_id' => $order->id,
                'method' => 'simulation',
                'status' => PaymentStatus::Pending,
            ]);

            if ($result === 'success') {
                $nextStatus = OrderStatus::Paid;
                $order->update(['status' => $nextStatus, 'expires_at' => null]);
                $payment->update(['status' => PaymentStatus::Success, 'paid_at' => now()]);
            } else {
                $nextStatus = OrderStatus::Cancelled;
                $order->update(['status' => $nextStatus, 'expires_at' => null]);
                $payment->update(['status' => $result === 'expired' ? PaymentStatus::Expired : PaymentStatus::Failed]);
                $this->restoreStock($order);
            }

            $this->dispatchStatusChanged($order, $previousStatus, $nextStatus);

            return $order->fresh(['store', 'items', 'payment']);
        }, attempts: 3);
    }

    /**
     * Pembatalan pesanan. Stok dikembalikan bila pesanan sudah dibayar atau belum dibayar.
     */
    public function cancel(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            if (! $order->canBeCancelledByBuyer()) {
                throw new InvalidStatusTransitionException($order->status, OrderStatus::Cancelled);
            }

            $previousStatus = $order->status;
            $wasPaid = in_array($previousStatus, [OrderStatus::Paid], strict: true);

            $order->update(['status' => OrderStatus::Cancelled, 'expires_at' => null]);

            if ($order->payment) {
                $order->payment->update([
                    'status' => $wasPaid ? PaymentStatus::RefundedSimulation : PaymentStatus::Failed,
                ]);
            }

            $this->restoreStock($order);
            $this->dispatchStatusChanged($order, $previousStatus, OrderStatus::Cancelled);

            return $order->fresh(['store', 'items', 'payment']);
        }, attempts: 3);
    }

    /**
     * Ubah status oleh Admin UMKM sesuai siklus.
     */
    public function updateStatus(Order $order, OrderStatus $next): Order
    {
        if (! $order->status->canTransitionTo($next)) {
            throw new InvalidStatusTransitionException($order->status, $next);
        }

        $previousStatus = $order->status;
        $order->update(['status' => $next]);

        $this->dispatchStatusChanged($order, $previousStatus, $next);

        return $order->fresh(['store', 'items', 'payment']);
    }

    /**
     * Batalkan otomatis pesanan yang melewati batas bayar (dipanggil scheduler).
     */
    public function expireOverdueOrders(): int
    {
        $expired = Order::query()
            ->where('status', OrderStatus::PendingPayment)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($expired as $order) {
            DB::transaction(function () use ($order) {
                $previousStatus = $order->status;
                $order->update(['status' => OrderStatus::Cancelled, 'expires_at' => null]);
                $order->payment?->update(['status' => PaymentStatus::Expired]);
                $this->restoreStock($order);
                $this->dispatchStatusChanged($order, $previousStatus, OrderStatus::Cancelled);
            }, attempts: 3);
        }

        return $expired->count();
    }

    /** Memastikan pesanan memang milik toko pada route (cegah BOLA lintas toko). */
    public function ensureBelongsToStore(Order $order, Store $store): void
    {
        if ($order->store_id !== $store->id) {
            throw new NotFoundHttpException('Resource tidak ditemukan.');
        }
    }

    private function restoreStock(Order $order): void
    {
        foreach ($order->items as $item) {
            $this->catalog->restoreStock((int) $item->product_id, (int) $item->quantity);
        }
    }

    private function dispatchStatusChanged(Order $order, OrderStatus $previous, OrderStatus $next): void
    {
        OrderStatusChanged::dispatch(
            orderId: (int) $order->id,
            orderCode: (string) $order->code,
            buyerId: (int) $order->user_id,
            storeId: (int) $order->store_id,
            previousStatus: $previous->value,
            newStatus: $next->value,
            occurredAt: now()->toIso8601String(),
        );
    }
}
