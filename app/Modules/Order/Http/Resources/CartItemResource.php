<?php

namespace App\Modules\Order\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CartItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $summary = $this->productSummary();

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'quantity' => (int) $this->quantity,
            'product' => $this->when($summary !== null, fn () => [
                'id' => $summary->id,
                'name' => $summary->name,
                'price' => $summary->price,
                'image_url' => $summary->imageUrl,
                'stock_quantity' => $summary->stockQuantity,
                'store' => [
                    'id' => $summary->storeId,
                    'name' => $summary->storeName,
                    'slug' => $summary->storeSlug,
                ],
            ]),
            'subtotal' => (int) $this->quantity * ($summary?->price ?? 0),
        ];
    }
}
