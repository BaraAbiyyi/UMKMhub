<?php

namespace App\Modules\Order\Models;

use App\Modules\Catalog\Data\ProductSummary;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'cart_id',
        'product_id',
        'quantity',
    ];

    /** Ringkasan DTO produk dari modul Catalog (bukan relasi Eloquent lintas modul). */
    private ?ProductSummary $productSummary = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function setProductSummary(?ProductSummary $summary): void
    {
        $this->productSummary = $summary;
    }

    public function productSummary(): ?ProductSummary
    {
        return $this->productSummary;
    }
}
