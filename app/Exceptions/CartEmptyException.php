<?php

namespace App\Exceptions;

class CartEmptyException extends ApiException
{
    public function __construct(string $message = 'Keranjang masih kosong.')
    {
        parent::__construct($message, 'CART_EMPTY', 422);
    }
}
