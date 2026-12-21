<?php

namespace App\Modules\Order\Policies;

use App\Models\User;
use App\Modules\Order\Models\CartItem;
use Illuminate\Auth\Access\Response;

class CartItemPolicy
{
    /**
     * Pembeli hanya boleh mengubah atau menghapus item keranjang miliknya (cegah BOLA dengan 404).
     */
    public function update(User $user, CartItem $cartItem): Response
    {
        $cartItem->loadMissing('cart');

        return $cartItem->cart?->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function delete(User $user, CartItem $cartItem): Response
    {
        $cartItem->loadMissing('cart');

        return $cartItem->cart?->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
