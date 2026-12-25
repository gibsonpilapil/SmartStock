<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Re-adding a product that was previously deleted (soft delete) must not
 * crash on the (user_id, barcode) unique index: the deleted row still
 * reserves its barcode. The create flow must find the trashed row, restore
 * it, and merge the incoming quantity into it.
 *
 * Regression test for the production incident of 2026-11-12: a product was
 * deleted at 21:05 Manila and re-added at 21:06 — every POST /api/products
 * returned HTTP 500 because findExistingStoreProduct() could not see the
 * soft-deleted row, so the insert hit the unique index.
 */
class ProductReviveDeletedTest extends TestCase
{
    use RefreshDatabase;

    protected User $managerA;
    protected User $managerB;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->managerA = User::factory()->create([
            'name' => 'Manager Store Alpha',
            'email' => 'manager.alpha@smart.stock',
            'role' => 'Manager',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->managerB = User::factory()->create([
            'name' => 'Manager Store Beta',
            'email' => 'manager.beta@smart.stock',
            'role' => 'Manager',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->category = Category::create([
            'name' => 'General Goods',
            'description' => 'General merchandise',
        ]);
    }

    private function productPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Revive Test Cola 1L',
            'category_id' => $this->category->id,
            'quantity' => 10,
            'unit_price' => 65.00,
            'unit' => 'bottle',
            'barcode' => '1122334455',
        ], $overrides);
    }

    private function createDeletedProduct(User $owner, array $overrides = []): Product
    {
        $product = Product::create(array_merge([
            'name' => 'Revive Test Cola 1L',
            'category_id' => $this->category->id,
            'quantity' => 10,
            'unit_price' => 65.00,
            'unit' => 'bottle',
            'barcode' => '1122334455',
            'user_id' => $owner->id,
        ], $overrides));

        $product->delete(); // soft delete — the row, and its barcode reservation, stay
        $this->assertTrue($product->trashed());

        return $product;
    }

    public function test_api_readding_deleted_product_with_same_barcode_restores_and_merges_instead_of_500(): void
    {
        Sanctum::actingAs($this->managerA);
        $deleted = $this->createDeletedProduct($this->managerA);

        $response = $this->postJson('/api/products', $this->productPayload(['quantity' => 5]));

        $response->assertStatus(200);
        $response->assertJsonPath('merged', true);
        $response->assertJsonPath('restored', true);
        $response->assertJsonPath('data.id', $deleted->id);

        // Same single row, alive again — no duplicate was inserted.
        $this->assertSame(1, Product::withTrashed()->count());
        $revived = Product::find($deleted->id);
        $this->assertNotNull($revived);
        $this->assertNull($revived->deleted_at);
        $this->assertSame(15, (int) $revived->quantity);

        // The restock is recorded in Stock Logs, like any duplicate merge.
        $this->assertTrue(
            Transaction::where('product_id', $deleted->id)
                ->where('type', 'stock_in')
                ->where('quantity', 5)
                ->exists()
        );
    }

    public function test_api_readding_deleted_product_matched_by_name_restores_it(): void
    {
        Sanctum::actingAs($this->managerA);
        $deleted = $this->createDeletedProduct($this->managerA);

        // No barcode on the re-add: the name match must find the trashed row.
        $response = $this->postJson('/api/products', $this->productPayload([
            'barcode' => null,
            'quantity' => 4,
        ]));

        $response->assertStatus(200);
        $response->assertJsonPath('merged', true);
        $response->assertJsonPath('restored', true);
        $response->assertJsonPath('data.id', $deleted->id);
        $this->assertSame(14, (int) $deleted->fresh()->quantity);
        $this->assertSame(1, Product::withTrashed()->count());
    }

    public function test_api_deleted_product_of_another_store_does_not_block_or_revive(): void
    {
        // Store Beta has a deleted product with this barcode. Store Alpha must
        // be able to create its own product with the same barcode (per-store
        // uniqueness), and Beta's deleted row must stay deleted.
        $betaDeleted = $this->createDeletedProduct($this->managerB);

        Sanctum::actingAs($this->managerA);
        $response = $this->postJson('/api/products', $this->productPayload(['quantity' => 7]));

        $response->assertStatus(201);
        $this->assertSame(2, Product::withTrashed()->count());
        $this->assertTrue($betaDeleted->fresh()->trashed());
        $this->assertSame(7, (int) Product::where('user_id', $this->managerA->id)->first()->quantity);
    }

    public function test_web_readding_deleted_product_with_same_barcode_restores_and_merges(): void
    {
        $deleted = $this->createDeletedProduct($this->managerA);

        $response = $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
            'user_name' => $this->managerA->name,
        ])->post('/products', $this->productPayload(['quantity' => 6]));

        $response->assertRedirect(route('products.index'));
        $response->assertSessionHas('success');

        $this->assertSame(1, Product::withTrashed()->count());
        $revived = Product::find($deleted->id);
        $this->assertNotNull($revived);
        $this->assertSame(16, (int) $revived->quantity);
    }
}
