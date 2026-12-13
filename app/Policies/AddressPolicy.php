<?php

namespace App\Policies;

use App\Models\Address;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AddressPolicy
{
    /**
     * Pembeli hanya boleh mengakses alamat miliknya (cegah BOLA dengan 404).
     */
    public function view(User $user, Address $address): Response
    {
        return $address->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Address $address): Response
    {
        return $address->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function delete(User $user, Address $address): Response
    {
        return $address->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
