<?php

namespace App\Modules\Order\Services;

use App\Models\User;
use App\Modules\Catalog\Contracts\ProductCatalog;
use App\Modules\Order\Models\Cart;
use App\Modules\Order\Models\CartItem;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CartService
{
    public function __construct(private ProductCatalog $catalog) {}

    public function getCart(User $user): Cart
    {
        $cart = Cart::firstOrCreate(['user_id' => $user->id])->load('items');

        $productIds = $cart->items
            ->pluck('product_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $summaries = $this->catalog->findMany($productIds);

        foreach ($cart->items as $item) {
            $item->setProductSummary($summaries[(int) $item->product_id] ?? null);
        }

        return $cart;
    }

    public function addItem(User $user, int $productId, int $quantity): Cart
    {
        if ($this->catalog->find($productId) === null) {
            throw new NotFoundHttpException('Resource tidak ditemukan.');
        }

        $cart = Cart::firstOrCreate(['user_id' => $user->id]);

        $existing = $cart->items()->where('product_id', $productId)->first();

        if ($existing) {
            $existing->update(['quantity' => $existing->quantity + $quantity]);
        } else {
            $cart->items()->create([
                'product_id' => $productId,
                'quantity' => $quantity,
            ]);
        }

        return $this->getCart($user);
    }

    public function updateItem(CartItem $item, int $quantity): Cart
    {
        $item->update(['quantity' => $quantity]);

        return $this->getCart($item->cart->user);
    }

    public function removeItem(CartItem $item): Cart
    {
        $user = $item->cart->user;
        $item->delete();

        return $this->getCart($user);
    }

    /**
     * Ringkasan per toko: subtotal, ongkir simulasi, total.
     *
     * @return array<int, array{store: array{id: int, name: string, slug: string}, subtotal: int, shipping_cost: int, total: int}>
     */
    public function groupedSummary(Cart $cart): array
    {
        $shipping = (int) config('umkmhub.shipping_cost');

        return $cart->items
            ->filter(fn (CartItem $item): bool => $item->productSummary() !== null)
            ->groupBy(fn (CartItem $item): int => $item->productSummary()->storeId)
            ->map(function ($items) use ($shipping) {
                $subtotal = $items->sum(fn (CartItem $item): int => $item->productSummary()->price * $item->quantity);
                $firstSummary = $items->first()->productSummary();

                return [
                    'store' => [
                        'id' => $firstSummary->storeId,
                        'name' => (string) $firstSummary->storeName,
                        'slug' => (string) $firstSummary->storeSlug,
                    ],
                    'subtotal' => $subtotal,
                    'shipping_cost' => $shipping,
                    'total' => $subtotal + $shipping,
                ];
            })
            ->values()
            ->all();
    }
}
