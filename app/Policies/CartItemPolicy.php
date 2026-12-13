<?php

namespace App\Policies;

use App\Models\CartItem;
use App\Models\User;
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
