<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Address;
use App\Models\Store;
use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Stock;
use App\Modules\Order\Models\Cart;
use App\Modules\Order\Models\CartItem;
use App\Modules\Order\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_requests_return_401_with_uniform_code(): void
    {
        $this->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');

        $this->postJson('/api/v1/orders/checkout', ['address_id' => 1])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');

        $this->getJson('/api/v1/admin/stats')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_login_returns_token_with_expiration_abilities_and_no_sensitive_fields(): void
    {
        $user = User::factory()->umkmAdmin()->create([
            'email' => 'toko@umkmhub.test',
            'password' => 'password123',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'toko@umkmhub.test',
            'password' => 'password123',
            'device_name' => 'postman-cli',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.role', UserRole::UmkmAdmin->value)
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token')
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'name', 'email', 'role', 'role_label'],
                    'token_type',
                    'access_token',
                    'expires_at',
                    'expires_in',
                ],
            ]);

        $this->assertNotNull($response->json('data.expires_at'));

        $token = $user->tokens()->first();
        $this->assertNotNull($token);
        $this->assertSame('postman-cli', $token->name);
        $this->assertSame($user->tokenAbilities(), $token->abilities);
        $this->assertNotNull($token->expires_at);
    }

    public function test_login_uses_uniform_error_message_for_unknown_email_and_wrong_password(): void
    {
        User::factory()->create([
            'email' => 'valid@umkmhub.test',
            'password' => 'password123',
        ]);

        $unknownEmail = $this->postJson('/api/v1/auth/login', [
            'email' => 'tidakada@umkmhub.test',
            'password' => 'password123',
        ])->assertUnauthorized();

        $wrongPassword = $this->postJson('/api/v1/auth/login', [
            'email' => 'valid@umkmhub.test',
            'password' => 'salah1234',
        ])->assertUnauthorized();

        $this->assertSame($unknownEmail->json('message'), $wrongPassword->json('message'));
        $this->assertSame('INVALID_CREDENTIALS', $unknownEmail->json('code'));
        $this->assertSame('INVALID_CREDENTIALS', $wrongPassword->json('code'));
    }

    public function test_logout_revokes_only_current_token_and_blocks_reuse(): void
    {
        $user = User::factory()->customer()->create(['password' => 'password123']);

        $tokenA = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
            'device_name' => 'device-a',
        ])->json('data.access_token');

        $tokenB = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
            'device_name' => 'device-b',
        ])->json('data.access_token');

        $this->withToken($tokenA)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($tokenA)
            ->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');

        $this->app['auth']->forgetGuards();

        $this->withToken($tokenB)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_expired_token_is_rejected_with_401(): void
    {
        $user = User::factory()->customer()->create();
        $expired = $user->createToken('old-device', $user->tokenAbilities(), now()->subMinute())->plainTextToken;

        $this->withToken($expired)
            ->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_sixth_login_attempt_for_same_email_and_ip_is_throttled(): void
    {
        User::factory()->create([
            'email' => 'target@umkmhub.test',
            'password' => 'password123',
        ]);
        User::factory()->create([
            'email' => 'other@umkmhub.test',
            'password' => 'password123',
        ]);

        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'target@umkmhub.test',
                'password' => 'wrong-pass',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'target@umkmhub.test',
            'password' => 'wrong-pass',
        ])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS');

        // Email berbeda dari IP yang sama tidak ikut terblokir (kunci email + IP).
        $this->postJson('/api/v1/auth/login', [
            'email' => 'other@umkmhub.test',
            'password' => 'password123',
        ])->assertOk();
    }

    public function test_checkout_rate_limit_blocks_eleventh_request_in_a_minute(): void
    {
        $customer = User::factory()->customer()->create();
        $address = Address::factory()->create(['user_id' => $customer->id]);
        Sanctum::actingAs($customer, $customer->tokenAbilities());

        foreach (range(1, 10) as $attempt) {
            $this->postJson('/api/v1/orders/checkout', ['address_id' => $address->id])
                ->assertStatus(422)
                ->assertJsonPath('code', 'CART_EMPTY');
        }

        $this->postJson('/api/v1/orders/checkout', ['address_id' => $address->id])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS');
    }

    public function test_register_ignores_role_in_request_body_to_prevent_mass_assignment(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Attacker',
            'email' => 'attacker@umkmhub.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'superadmin',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.role', UserRole::Customer->value);

        $this->assertDatabaseHas('users', [
            'email' => 'attacker@umkmhub.test',
            'role' => UserRole::Customer->value,
        ]);
    }

    public function test_tokens_without_required_ability_are_rejected_with_403(): void
    {
        $category = Category::factory()->create();
        $admin = User::factory()->umkmAdmin()->create();
        $store = Store::factory()->approved()->create([
            'owner_id' => $admin->id,
            'category_id' => $category->id,
        ]);

        Sanctum::actingAs($admin, ['stores:read']);
        $this->postJson("/api/v1/my-stores/{$store->id}/products", [
            'category_id' => $category->id,
            'name' => 'Kopi Test',
            'price' => 25000,
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $superadmin = User::factory()->superadmin()->create();
        Sanctum::actingAs($superadmin, ['orders:read']);
        $this->postJson('/api/v1/categories', ['name' => 'Elektronik'])
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $customer = User::factory()->customer()->create();
        Sanctum::actingAs($customer, ['orders:read']);
        $this->postJson('/api/v1/orders/checkout', ['address_id' => 1])
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_role_and_gate_prevent_broken_function_level_authorization(): void
    {
        $customer = User::factory()->customer()->create();
        $umkmAdmin = User::factory()->umkmAdmin()->create();
        $pendingStore = Store::factory()->pending()->create();

        Sanctum::actingAs($customer, $customer->tokenAbilities());
        $this->postJson('/api/v1/categories', ['name' => 'Ilegal'])
            ->assertForbidden();

        Sanctum::actingAs($umkmAdmin, $umkmAdmin->tokenAbilities());
        $this->postJson("/api/v1/admin/stores/{$pendingStore->id}/approve")
            ->assertForbidden();

        $this->postJson('/api/v1/cart/items', ['product_id' => 1, 'quantity' => 1])
            ->assertForbidden();
    }

    public function test_buyer_cannot_access_or_mutate_other_buyers_resources_returning_404(): void
    {
        $buyerA = User::factory()->customer()->create();
        $buyerB = User::factory()->customer()->create();

        $addressA = Address::factory()->create(['user_id' => $buyerA->id]);
        $orderA = Order::factory()->create(['user_id' => $buyerA->id]);

        $store = Store::factory()->approved()->create();
        $product = Product::factory()->create(['store_id' => $store->id]);
        $cartA = Cart::create(['user_id' => $buyerA->id]);
        $cartItemA = CartItem::create([
            'cart_id' => $cartA->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        Sanctum::actingAs($buyerB, $buyerB->tokenAbilities());

        $this->getJson("/api/v1/orders/{$orderA->id}")
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');

        $this->postJson("/api/v1/orders/{$orderA->id}/cancel")
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');

        $this->postJson("/api/v1/orders/{$orderA->id}/simulate-payment", ['result' => 'success'])
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');

        $this->putJson("/api/v1/addresses/{$addressA->id}", ['city' => 'Surabaya'])
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');

        $this->deleteJson("/api/v1/addresses/{$addressA->id}")
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');

        $this->patchJson("/api/v1/cart/items/{$cartItemA->id}", ['quantity' => 5])
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');

        $this->deleteJson("/api/v1/cart/items/{$cartItemA->id}")
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');
    }

    public function test_store_admin_cannot_mutate_another_stores_order_stock_or_product_via_own_store_route(): void
    {
        $category = Category::factory()->create();
        $adminA = User::factory()->umkmAdmin()->create();
        $storeA = Store::factory()->approved()->create([
            'owner_id' => $adminA->id,
            'category_id' => $category->id,
        ]);

        $storeB = Store::factory()->approved()->create(['category_id' => $category->id]);
        $productB = Product::factory()->create([
            'store_id' => $storeB->id,
            'category_id' => $category->id,
            'price' => 30000,
        ]);
        $stockB = Stock::factory()->create(['product_id' => $productB->id, 'quantity' => 25, 'version' => 1]);
        $orderB = Order::factory()->paid()->create(['store_id' => $storeB->id]);

        Sanctum::actingAs($adminA, $adminA->tokenAbilities());

        $this->patchJson("/api/v1/my-stores/{$storeA->id}/orders/{$orderB->id}/status", [
            'status' => OrderStatus::Processing->value,
        ])
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');
        $this->assertDatabaseHas('orders', ['id' => $orderB->id, 'status' => OrderStatus::Paid->value]);

        $this->patchJson("/api/v1/my-stores/{$storeA->id}/stocks/{$stockB->id}", [
            'quantity' => 0,
            'version' => 1,
        ])
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');
        $this->assertDatabaseHas('stocks', ['id' => $stockB->id, 'quantity' => 25]);

        $this->putJson("/api/v1/my-stores/{$storeA->id}/products/{$productB->id}", [
            'price' => 1,
        ])->assertNotFound();
        $this->assertDatabaseHas('products', ['id' => $productB->id, 'price' => 30000]);
    }

    public function test_cors_allows_configured_origin_and_blocks_unknown_origin(): void
    {
        $allowed = $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'Authorization, Content-Type',
        ])->options('/api/v1/auth/login');

        $allowed->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');

        $blocked = $this->withHeaders([
            'Origin' => 'https://attacker.example',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'Authorization, Content-Type',
        ])->options('/api/v1/auth/login');

        $this->assertNotSame('*', $blocked->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('https://attacker.example', $blocked->headers->get('Access-Control-Allow-Origin'));
    }
}
