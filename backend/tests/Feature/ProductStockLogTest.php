<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductStockLogTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->create([
            'name' => 'Manager Store Alpha',
            'email' => 'manager.alpha@smart.stock',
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
            'name' => 'Stock Log Test Rice 5kg',
            'category_id' => $this->category->id,
            'quantity' => 50,
            'unit_price' => 250.00,
            'unit' => 'sack',
        ], $overrides);
    }

    public function test_creating_product_with_initial_stock_writes_stock_in_log(): void
    {
        Sanctum::actingAs($this->manager);

        $response = $this->postJson('/api/products', $this->productPayload(['quantity' => 50]));
        $response->assertStatus(201);

        $product = Product::where('name', 'Stock Log Test Rice 5kg')->firstOrFail();

        $this->assertDatabaseHas('transactions', [
            'product_id' => $product->id,
            'user_id' => $this->manager->id,
            'type' => 'stock_in',
            'quantity' => 50,
        ]);
    }

    public function test_creating_product_with_zero_stock_writes_no_log(): void
    {
        Sanctum::actingAs($this->manager);

        $response = $this->postJson('/api/products', $this->productPayload(['quantity' => 0]));
        $response->assertStatus(201);

        $this->assertSame(0, Transaction::count());
    }

    public function test_increasing_quantity_via_edit_writes_stock_in_for_the_difference(): void
    {
        Sanctum::actingAs($this->manager);

        $product = Product::create([
            'name' => 'Edit Increase Test',
            'category_id' => $this->category->id,
            'quantity' => 10,
            'unit_price' => 100.00,
            'unit' => 'pc',
            'user_id' => $this->manager->id,
        ]);

        $response = $this->putJson("/api/products/{$product->id}", ['quantity' => 25]);
        $response->assertStatus(200);

        $this->assertDatabaseHas('transactions', [
            'product_id' => $product->id,
            'user_id' => $this->manager->id,
            'type' => 'stock_in',
            'quantity' => 15,
        ]);
    }

    public function test_decreasing_quantity_via_edit_writes_stock_out_for_the_difference(): void
    {
        Sanctum::actingAs($this->manager);

        $product = Product::create([
            'name' => 'Edit Decrease Test',
            'category_id' => $this->category->id,
            'quantity' => 25,
            'unit_price' => 100.00,
            'unit' => 'pc',
            'user_id' => $this->manager->id,
        ]);

        $response = $this->putJson("/api/products/{$product->id}", ['quantity' => 5]);
        $response->assertStatus(200);

        $this->assertDatabaseHas('transactions', [
            'product_id' => $product->id,
            'user_id' => $this->manager->id,
            'type' => 'stock_out',
            'quantity' => 20,
        ]);
    }

    public function test_edit_without_quantity_change_writes_no_log(): void
    {
        Sanctum::actingAs($this->manager);

        $product = Product::create([
            'name' => 'Edit No Change Test',
            'category_id' => $this->category->id,
            'quantity' => 10,
            'unit_price' => 100.00,
            'unit' => 'pc',
            'user_id' => $this->manager->id,
        ]);

        $response = $this->putJson("/api/products/{$product->id}", ['name' => 'Edit No Change Test Renamed']);
        $response->assertStatus(200);

        $this->assertSame(0, Transaction::count());
    }
}
