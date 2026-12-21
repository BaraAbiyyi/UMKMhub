<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Exceptions\StockConflictException;
use App\Models\Address;
use App\Models\Store;
use App\Models\User;
use App\Modules\Calendar\Contracts\HolidayCalendar;
use App\Modules\Calendar\Data\HolidayDateStatus;
use App\Modules\Catalog\Contracts\ProductCatalog;
use App\Modules\Catalog\Data\ProductSummary;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Stock;
use App\Modules\Notification\Listeners\RecordOrderStatusNotification;
use App\Modules\Order\Events\OrderStatusChanged;
use App\Modules\Order\Models\Cart;
use App\Modules\Order\Models\CartItem;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Shipping\Contracts\ShippingEstimator;
use App\Modules\Shipping\Data\ShippingEstimate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ModularArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_catalog_contract_returns_readonly_dto_and_checks_purchasable(): void
    {
        $category = Category::factory()->create();
        $approvedStore = Store::factory()->approved()->create(['category_id' => $category->id]);
        $pendingStore = Store::factory()->pending()->create(['category_id' => $category->id]);

        $purchasable = Product::factory()->create([
            'store_id' => $approvedStore->id,
            'category_id' => $category->id,
            'name' => 'Keripik Tempe Premium',
            'price' => 20000,
            'is_active' => true,
        ]);
        Stock::factory()->create(['product_id' => $purchasable->id, 'quantity' => 12, 'version' => 1]);

        $inactive = Product::factory()->inactive()->create([
            'store_id' => $approvedStore->id,
            'category_id' => $category->id,
        ]);
        Stock::factory()->create(['product_id' => $inactive->id, 'quantity' => 5, 'version' => 1]);

        $pendingStoreProduct = Product::factory()->create([
            'store_id' => $pendingStore->id,
            'category_id' => $category->id,
            'is_active' => true,
        ]);
        Stock::factory()->create(['product_id' => $pendingStoreProduct->id, 'quantity' => 5, 'version' => 1]);

        $catalog = app(ProductCatalog::class);

        $summary = $catalog->find($purchasable->id);

        $this->assertInstanceOf(ProductSummary::class, $summary);
        $this->assertSame($purchasable->id, $summary->id);
        $this->assertSame($approvedStore->id, $summary->storeId);
        $this->assertSame('Keripik Tempe Premium', $summary->name);
        $this->assertSame(20000, $summary->price);
        $this->assertSame(12, $summary->stockQuantity);
        $this->assertSame(1, $summary->stockVersion);
        $this->assertTrue($catalog->isPurchasable($purchasable->id));
        $this->assertFalse($catalog->isPurchasable($inactive->id));
        $this->assertFalse($catalog->isPurchasable($pendingStoreProduct->id));
        $this->assertNull($catalog->find(999999));
        $this->assertFalse($catalog->isPurchasable(999999));
    }

    public function test_product_catalog_reserve_and_restore_stock_handles_insufficient_stock(): void
    {
        $category = Category::factory()->create();
        $store = Store::factory()->approved()->create(['category_id' => $category->id]);
        $product = Product::factory()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'price' => 15000,
        ]);
        Stock::factory()->create(['product_id' => $product->id, 'quantity' => 5, 'version' => 1]);

        $catalog = app(ProductCatalog::class);

        $reserved = $catalog->reserveStock($product->id, 3);
        $this->assertSame(2, $reserved->stockQuantity);
        $this->assertSame(2, $reserved->stockVersion);

        $catalog->restoreStock($product->id, 3);
        $this->assertDatabaseHas('stocks', [
            'product_id' => $product->id,
            'quantity' => 5,
            'version' => 3,
        ]);

        try {
            $catalog->reserveStock($product->id, 10);
            $this->fail('Seharusnya StockConflictException dilempar ketika stok tidak cukup.');
        } catch (StockConflictException $e) {
            $this->assertSame('INSUFFICIENT_STOCK', $e->errorCode());
        }

        $this->assertDatabaseHas('stocks', [
            'product_id' => $product->id,
            'quantity' => 5,
            'version' => 3,
        ]);
    }

    public function test_calendar_and_shipping_contracts_return_readonly_dtos(): void
    {
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake([
            '*/publicholidays/2026/ID' => Http::response([
                ['date' => '2026-08-17', 'localName' => 'Hari Kemerdekaan'],
            ], 200),
        ]);

        $calendar = app(HolidayCalendar::class);
        $shipping = app(ShippingEstimator::class);

        $holidayStatus = $calendar->checkDate(Carbon::parse('2026-08-17'));
        $estimate = $shipping->estimate('Malang', Carbon::parse('2026-08-17'));

        $this->assertInstanceOf(HolidayDateStatus::class, $holidayStatus);
        $this->assertTrue($holidayStatus->isHoliday);
        $this->assertSame('2026-08-17', $holidayStatus->date);

        $this->assertInstanceOf(ShippingEstimate::class, $estimate);
        $this->assertSame('Malang', $estimate->city);
        $this->assertSame('2026-08-18', $estimate->estimatedShipDate);
        $this->assertSame('2026-08-20', $estimate->estimatedArrivalDate);
        $this->assertTrue($estimate->isHolidayAdjusted);
    }

    public function test_order_status_changed_event_dispatches_and_notification_listener_handles_it(): void
    {
        $category = Category::factory()->create();
        $owner = User::factory()->umkmAdmin()->create();
        $store = Store::factory()->approved()->create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
        ]);
        $product = Product::factory()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'price' => 30000,
        ]);
        Stock::factory()->create(['product_id' => $product->id, 'quantity' => 10]);

        $customer = User::factory()->customer()->create();
        $address = Address::factory()->default()->create(['user_id' => $customer->id]);
        $cart = Cart::create(['user_id' => $customer->id]);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 1]);

        Sanctum::actingAs($customer, $customer->tokenAbilities());

        $checkout = $this->postJson('/api/v1/orders/checkout', ['address_id' => $address->id])
            ->assertCreated();
        $orderId = (int) $checkout->json('data.0.id');
        $orderCode = (string) $checkout->json('data.0.code');

        Event::fake([OrderStatusChanged::class]);
        Event::assertListening(OrderStatusChanged::class, RecordOrderStatusNotification::class);

        $this->postJson("/api/v1/orders/{$orderId}/simulate-payment", ['result' => 'success'])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Paid->value);

        Event::assertDispatched(OrderStatusChanged::class, function (OrderStatusChanged $event) use ($orderId, $orderCode, $customer, $store): bool {
            return $event->orderId === $orderId
                && $event->orderCode === $orderCode
                && $event->buyerId === $customer->id
                && $event->storeId === $store->id
                && $event->previousStatus === OrderStatus::PendingPayment->value
                && $event->newStatus === OrderStatus::Paid->value
                && $event->occurredAt !== '';
        });
    }

    public function test_invalid_order_status_transition_does_not_dispatch_event(): void
    {
        $owner = User::factory()->umkmAdmin()->create();
        $store = Store::factory()->approved()->create(['owner_id' => $owner->id]);
        $order = Order::factory()->paid()->create(['store_id' => $store->id]);

        Sanctum::actingAs($owner, $owner->tokenAbilities());
        Event::fake([OrderStatusChanged::class]);

        $this->patchJson("/api/v1/my-stores/{$store->id}/orders/{$order->id}/status", [
            'status' => OrderStatus::Completed->value,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');

        Event::assertNotDispatched(OrderStatusChanged::class);
    }

    public function test_notification_listener_records_log_when_order_status_changes(): void
    {
        $owner = User::factory()->umkmAdmin()->create();
        $store = Store::factory()->approved()->create(['owner_id' => $owner->id]);
        $order = Order::factory()->paid()->create(['store_id' => $store->id]);

        Sanctum::actingAs($owner, $owner->tokenAbilities());

        Log::shouldReceive('info')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === 'Order status notification recorded'
                && $context['order_id'] === $order->id
                && $context['order_code'] === $order->code
                && $context['previous_status'] === OrderStatus::Paid->value
                && $context['new_status'] === OrderStatus::Processing->value);

        $this->patchJson("/api/v1/my-stores/{$store->id}/orders/{$order->id}/status", [
            'status' => OrderStatus::Processing->value,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Processing->value);
    }

    public function test_catalog_deletion_blocks_product_with_order_items_via_dip_contract(): void
    {
        $owner = User::factory()->umkmAdmin()->create();
        $category = Category::factory()->create();
        $store = Store::factory()->approved()->create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
        ]);
        $product = Product::factory()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'price' => 25000,
        ]);
        $order = Order::factory()->paid()->create(['store_id' => $store->id]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => $product->price,
            'quantity' => 1,
        ]);

        Sanctum::actingAs($owner, $owner->tokenAbilities());

        $this->deleteJson("/api/v1/my-stores/{$store->id}/products/{$product->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'PRODUCT_HAS_RELATIONS');

        $this->assertModelExists($product);
    }
}
