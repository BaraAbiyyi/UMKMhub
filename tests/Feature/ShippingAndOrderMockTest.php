<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Address;
use App\Models\Store;
use App\Models\User;
use App\Modules\Calendar\Contracts\HolidayCalendar;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Stock;
use App\Modules\Order\Models\Cart;
use App\Modules\Order\Models\CartItem;
use App\Modules\Order\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Tests\TestCase;

class ShippingAndOrderMockTest extends TestCase
{
    use RefreshDatabase;

    public function test_shipping_estimate_uses_frozen_time_and_mocked_holiday_client(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 09:00:00'));

        $this->mock(HolidayCalendar::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isHoliday')
                ->twice()
                ->andReturnUsing(fn (Carbon $date): bool => $date->toDateString() === '2026-12-25');
        });

        $this->getJson('/api/v1/shipping/estimate?city=Malang')
            ->assertOk()
            ->assertJsonPath('data.city', 'Malang')
            ->assertJsonPath('data.order_date', '2026-12-25')
            ->assertJsonPath('data.estimated_ship_date', '2026-12-26')
            ->assertJsonPath('data.estimated_arrival_date', '2026-12-28')
            ->assertJsonPath('data.is_holiday_adjusted', true);
    }

    public function test_shipping_estimate_caps_holiday_shift_at_fourteen_days(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 08:00:00'));

        $this->mock(HolidayCalendar::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isHoliday')
                ->times(14)
                ->andReturn(true);
        });

        $this->getJson('/api/v1/shipping/estimate?order_date=2026-12-01')
            ->assertOk()
            ->assertJsonPath('data.order_date', '2026-12-01')
            ->assertJsonPath('data.estimated_ship_date', '2026-12-15')
            ->assertJsonPath('data.estimated_arrival_date', '2026-12-17')
            ->assertJsonPath('data.is_holiday_adjusted', true);
    }

    public function test_order_expiry_window_is_deterministic_with_frozen_time(): void
    {
        $frozenStart = Carbon::parse('2026-12-10 10:00:00');
        $this->travelTo($frozenStart);

        $category = Category::factory()->create();
        $store = Store::factory()->approved()->create(['category_id' => $category->id]);
        $product = Product::factory()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'price' => 25000,
        ]);
        Stock::factory()->create(['product_id' => $product->id, 'quantity' => 10]);

        $customer = User::factory()->customer()->create();
        $address = Address::factory()->default()->create(['user_id' => $customer->id]);
        $cart = Cart::create(['user_id' => $customer->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        Sanctum::actingAs($customer, $customer->tokenAbilities());

        $expectedExpiry = $frozenStart->copy()
            ->addMinutes((int) config('umkmhub.payment_expiry_minutes'))
            ->toIso8601String();

        $response = $this->postJson('/api/v1/orders/checkout', ['address_id' => $address->id])
            ->assertCreated()
            ->assertJsonPath('data.0.expires_at', $expectedExpiry);

        $orderId = (int) $response->json('data.0.id');

        // Sebelum batas kedaluwarsa tercapai, pesanan tidak dibatalkan.
        $this->travel(10)->minutes();
        $this->assertSame(0, app(OrderService::class)->expireOverdueOrders());
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => OrderStatus::PendingPayment->value,
        ]);

        // Setelah melewati batas bayar, pesanan otomatis dibatalkan dan stok kembali.
        $this->travel(6)->minutes();
        $this->assertSame(1, app(OrderService::class)->expireOverdueOrders());
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => OrderStatus::Cancelled->value,
        ]);
        $this->assertDatabaseHas('stocks', [
            'product_id' => $product->id,
            'quantity' => 10,
        ]);
    }
}
