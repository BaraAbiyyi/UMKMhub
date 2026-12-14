<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Store;
use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Stock;
use App\Modules\Order\Models\Cart;
use App\Modules\Order\Models\CartItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiContractTest extends TestCase
{
    use RefreshDatabase;

    private static function isIso8601(?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        return preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:[+-]\d{2}:\d{2}|Z)$/', $value) === 1;
    }

    public function test_me_response_matches_user_resource_contract(): void
    {
        $category = Category::factory()->create();
        $admin = User::factory()->umkmAdmin()->create();
        Store::factory()->approved()->create([
            'owner_id' => $admin->id,
            'category_id' => $category->id,
        ]);

        Sanctum::actingAs($admin, $admin->tokenAbilities());

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertExactJsonStructure([
                'data' => [
                    'id',
                    'name',
                    'email',
                    'role',
                    'role_label',
                    'stores' => [
                        '*' => [
                            'id',
                            'name',
                            'slug',
                            'description',
                            'logo_url',
                            'city',
                            'address',
                            'phone',
                            'status',
                            'status_label',
                            'rejection_reason',
                            'category' => ['id', 'name'],
                            'submitted_at',
                            'reviewed_at',
                            'created_at',
                        ],
                    ],
                    'created_at',
                ],
            ])
            ->assertJson(fn (AssertableJson $json): AssertableJson => $json
                ->has('data', fn (AssertableJson $d): AssertableJson => $d
                    ->whereAllType([
                        'id' => 'integer',
                        'name' => 'string',
                        'email' => 'string',
                        'role' => 'string',
                        'role_label' => 'string',
                        'stores' => 'array',
                    ])
                    ->where('role', 'umkm_admin')
                    ->where('created_at', self::isIso8601(...))
                    ->etc()));
    }

    public function test_product_detail_response_matches_product_resource_contract(): void
    {
        $category = Category::factory()->create();
        $store = Store::factory()->approved()->create(['category_id' => $category->id]);
        $product = Product::factory()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'is_active' => true,
        ]);
        Stock::factory()->create(['product_id' => $product->id, 'quantity' => 15, 'version' => 1]);

        $this->getJson("/api/v1/products/{$product->id}")
            ->assertOk()
            ->assertExactJsonStructure([
                'data' => [
                    'id',
                    'name',
                    'description',
                    'price',
                    'image_url',
                    'category' => ['id', 'name'],
                    'store' => ['id', 'name', 'slug', 'city', 'logo_url'],
                    'stock' => ['id', 'quantity', 'version'],
                    'is_active',
                    'created_at',
                ],
            ])
            ->assertJson(fn (AssertableJson $json): AssertableJson => $json
                ->has('data', fn (AssertableJson $d): AssertableJson => $d
                    ->whereAllType([
                        'id' => 'integer',
                        'name' => 'string',
                        'price' => 'integer',
                        'is_active' => 'boolean',
                        'category.id' => 'integer',
                        'category.name' => 'string',
                        'store.id' => 'integer',
                        'store.name' => 'string',
                        'store.slug' => 'string',
                        'store.city' => 'string',
                        'stock.id' => 'integer',
                        'stock.quantity' => 'integer',
                        'stock.version' => 'integer',
                    ])
                    ->where('created_at', self::isIso8601(...))
                    ->etc()));
    }

    public function test_order_detail_response_matches_order_resource_contract(): void
    {
        $category = Category::factory()->create();
        $store = Store::factory()->approved()->create(['category_id' => $category->id]);
        $product = Product::factory()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'price' => 15000,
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

        $orderId = $this->postJson('/api/v1/orders/checkout', ['address_id' => $address->id])
            ->assertCreated()
            ->json('data.0.id');

        $this->getJson("/api/v1/orders/{$orderId}")
            ->assertOk()
            ->assertExactJsonStructure([
                'data' => [
                    'id',
                    'code',
                    'status',
                    'status_label',
                    'subtotal',
                    'shipping_cost',
                    'total',
                    'shipping_address' => ['recipient', 'phone', 'address', 'city'],
                    'expires_at',
                    'can_cancel',
                    'store' => ['id', 'name', 'slug'],
                    'buyer' => ['id', 'name'],
                    'items' => [
                        '*' => ['id', 'product_id', 'product_name', 'unit_price', 'quantity', 'subtotal'],
                    ],
                    'payment' => ['status', 'paid_at'],
                    'created_at',
                ],
            ])
            ->assertJson(fn (AssertableJson $json): AssertableJson => $json
                ->has('data', fn (AssertableJson $d): AssertableJson => $d
                    ->whereAllType([
                        'id' => 'integer',
                        'code' => 'string',
                        'subtotal' => 'integer',
                        'shipping_cost' => 'integer',
                        'total' => 'integer',
                        'can_cancel' => 'boolean',
                        'store.id' => 'integer',
                        'buyer.id' => 'integer',
                    ])
                    ->where('status', fn (string $s): bool => in_array($s, [
                        'pending_payment', 'paid', 'processing', 'shipped', 'completed', 'cancelled',
                    ], true))
                    ->where('expires_at', self::isIso8601(...))
                    ->where('created_at', self::isIso8601(...))
                    ->etc()));
    }

    public function test_shipping_estimate_response_matches_contract(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response([])]);

        $this->getJson('/api/v1/shipping/estimate?city=Malang&order_date=2026-12-20')
            ->assertOk()
            ->assertExactJsonStructure([
                'data' => [
                    'city',
                    'shipping_cost',
                    'order_date',
                    'estimated_ship_date',
                    'estimated_arrival_date',
                    'is_holiday_adjusted',
                    'holiday_note',
                ],
            ])
            ->assertJson(fn (AssertableJson $json): AssertableJson => $json
                ->has('data', fn (AssertableJson $d): AssertableJson => $d
                    ->whereAllType([
                        'city' => 'string',
                        'shipping_cost' => 'integer',
                        'order_date' => 'string',
                        'estimated_ship_date' => 'string',
                        'estimated_arrival_date' => 'string',
                        'is_holiday_adjusted' => 'boolean',
                        'holiday_note' => 'null',
                    ])));
    }

    public function test_error_responses_follow_uniform_contract_schema(): void
    {
        $this->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertExactJsonStructure(['message', 'code'])
            ->assertJsonPath('code', 'UNAUTHENTICATED');

        $customer = User::factory()->customer()->create();
        Sanctum::actingAs($customer, $customer->tokenAbilities());

        $this->getJson('/api/v1/admin/stats')
            ->assertForbidden()
            ->assertExactJsonStructure(['message', 'code'])
            ->assertJsonPath('code', 'FORBIDDEN_ROLE_ACCESS');

        $this->getJson('/api/v1/orders/999999')
            ->assertNotFound()
            ->assertExactJsonStructure(['message', 'code'])
            ->assertJsonPath('code', 'NOT_FOUND');

        $this->postJson('/api/v1/orders/checkout', [])
            ->assertUnprocessable()
            ->assertExactJsonStructure(['message', 'errors'])
            ->assertJsonValidationErrorFor('address_id');

        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'ratelimit-contract@umkmhub.test',
                'password' => 'salah1234',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ratelimit-contract@umkmhub.test',
            'password' => 'salah1234',
        ])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertExactJsonStructure(['message', 'code'])
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS');
    }
}
