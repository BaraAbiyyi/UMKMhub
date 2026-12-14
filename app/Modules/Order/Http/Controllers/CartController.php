<?php

namespace App\Modules\Order\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Order\Http\Requests\StoreCartItemRequest;
use App\Modules\Order\Http\Requests\UpdateCartItemRequest;
use App\Modules\Order\Http\Resources\CartItemResource;
use App\Modules\Order\Models\Cart;
use App\Modules\Order\Models\CartItem;
use App\Modules\Order\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CartController extends Controller
{
    public function __construct(private CartService $service) {}

    public function show(Request $request): JsonResponse
    {
        $cart = $this->service->getCart($request->user());

        return $this->payload($cart);
    }

    public function store(StoreCartItemRequest $request): JsonResponse
    {
        $cart = $this->service->addItem(
            $request->user(),
            (int) $request->validated()['product_id'],
            (int) $request->validated()['quantity'],
        );

        return $this->payload($cart)->setStatusCode(201);
    }

    public function update(UpdateCartItemRequest $request, CartItem $cartItem): JsonResponse
    {
        Gate::authorize('update', $cartItem);

        return $this->payload($this->service->updateItem($cartItem, (int) $request->validated()['quantity']));
    }

    public function destroy(CartItem $cartItem): JsonResponse
    {
        Gate::authorize('delete', $cartItem);

        return $this->payload($this->service->removeItem($cartItem));
    }

    private function payload(Cart $cart): JsonResponse
    {
        $groups = $this->service->groupedSummary($cart);
        $grandTotal = array_sum(array_column($groups, 'total'));

        return response()->json([
            'data' => [
                'items' => CartItemResource::collection($cart->items),
                'groups' => $groups,
                'grand_total' => $grandTotal,
            ],
        ]);
    }
}
