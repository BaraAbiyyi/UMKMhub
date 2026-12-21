<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Modules\Catalog\Models\Category;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductValidationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Skenario input tidak valid untuk pembuatan produk toko (EP & BVA).
     *
     * @return array<string, array{0: Closure(array<string, mixed>, int): array<string, mixed>, 1: string}>
     */
    public static function invalidProductPayloads(): array
    {
        return [
            'category_id kosong' => [
                fn (array $payload, int $categoryId): array => array_diff_key($payload, ['category_id' => true]),
                'category_id',
            ],
            'category_id tidak ditemukan' => [
                fn (array $payload, int $categoryId): array => [...$payload, 'category_id' => $categoryId + 9999],
                'category_id',
            ],
            'name kosong' => [
                fn (array $payload, int $categoryId): array => array_diff_key($payload, ['name' => true]),
                'name',
            ],
            'name melebihi batas 150 karakter (151)' => [
                fn (array $payload, int $categoryId): array => [...$payload, 'name' => str_repeat('a', 151)],
                'name',
            ],
            'price negatif (-1)' => [
                fn (array $payload, int $categoryId): array => [...$payload, 'price' => -1],
                'price',
            ],
            'price bukan integer' => [
                fn (array $payload, int $categoryId): array => [...$payload, 'price' => 'seribu'],
                'price',
            ],
        ];
    }

    #[DataProvider('invalidProductPayloads')]
    public function test_invalid_product_payload_is_rejected_without_side_effects(
        Closure $mutate,
        string $field,
    ): void {
        $category = Category::factory()->create();
        $admin = User::factory()->umkmAdmin()->create();
        $store = Store::factory()->approved()->create([
            'owner_id' => $admin->id,
            'category_id' => $category->id,
        ]);

        Sanctum::actingAs($admin, $admin->tokenAbilities());

        $valid = [
            'category_id' => $category->id,
            'name' => 'Keripik Tempe Spesial',
            'description' => 'Varian original renyah',
            'price' => 15000,
            'is_active' => true,
        ];

        $this->postJson("/api/v1/my-stores/{$store->id}/products", $mutate($valid, $category->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor($field);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_boundary_valid_product_values_are_accepted(): void
    {
        $category = Category::factory()->create();
        $admin = User::factory()->umkmAdmin()->create();
        $store = Store::factory()->approved()->create([
            'owner_id' => $admin->id,
            'category_id' => $category->id,
        ]);

        Sanctum::actingAs($admin, $admin->tokenAbilities());

        $this->postJson("/api/v1/my-stores/{$store->id}/products", [
            'category_id' => $category->id,
            'name' => str_repeat('K', 150),
            'price' => 0,
        ])
            ->assertCreated()
            ->assertHeader('Location')
            ->assertJsonPath('data.price', 0);

        $this->assertDatabaseCount('products', 1);
    }
}
