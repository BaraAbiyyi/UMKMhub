<?php

namespace App\Modules\Order\Policies;

use App\Models\User;
use App\Modules\Order\Models\Order;
use Illuminate\Auth\Access\Response;

class OrderPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        return $user->isSuperadmin() ? true : null;
    }

    /**
     * Melihat detail pesanan: pembeli atau pemilik toko pesanan; lainnya 404 agar ID tidak bocor (anti-BOLA).
     */
    public function view(User $user, Order $order): Response
    {
        $order->loadMissing('store');

        return ($order->user_id === $user->id || $order->store?->owner_id === $user->id)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Pembatalan pesanan: hanya pemilik pesanan (validasi transisi status di OrderService).
     */
    public function cancel(User $user, Order $order): Response
    {
        return $order->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Simulasi pembayaran: hanya pembeli pemilik pesanan (cegah BOLA dengan 404).
     */
    public function pay(User $user, Order $order): Response
    {
        return $order->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Ubah status pesanan: hanya pemilik toko pesanan (cegah BOLA lintas toko dengan 404).
     */
    public function updateStatus(User $user, Order $order): Response
    {
        $order->loadMissing('store');

        return $order->store?->owner_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
