<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $managerA;
    protected User $managerB;
    protected User $cashierA;
    protected User $cashierB;
    protected Category $category;
    protected Product $productA;
    protected Product $productB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'System Admin',
            'email' => 'admin@smart.stock',
            'role' => 'Admin',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->managerA = User::factory()->create([
            'name' => 'Manager Store Alpha',
            'email' => 'manager.a@smart.stock',
            'role' => 'Manager',
            'status' => 'Active',
            'created_by' => $this->admin->id,
            'password' => bcrypt('password123'),
        ]);

        $this->managerB = User::factory()->create([
            'name' => 'Manager Store Beta',
            'email' => 'manager.b@smart.stock',
            'role' => 'Manager',
            'status' => 'Active',
            'created_by' => $this->admin->id,
            'password' => bcrypt('password123'),
        ]);

        $this->cashierA = User::factory()->create([
            'name' => 'Cashier Alpha',
            'email' => 'cashier.a@store.com',
            'role' => 'Cashier',
            'status' => 'Active',
            'created_by' => $this->managerA->id,
            'password' => bcrypt('password123'),
        ]);

        $this->cashierB = User::factory()->create([
            'name' => 'Cashier Beta',
            'email' => 'cashier.b@store.com',
            'role' => 'Cashier',
            'status' => 'Active',
            'created_by' => $this->managerB->id,
            'password' => bcrypt('password123'),
        ]);

        $this->category = Category::create([
            'name' => 'General Goods',
            'description' => 'General merchandise',
        ]);

        $this->productA = Product::create([
            'name' => 'Alpha Special Rice 25kg',
            'category_id' => $this->category->id,
            'quantity' => 10,
            'min_stock' => 2,
            'max_stock' => 30,
            'unit_price' => 1250.00,
            'unit' => 'sack',
            'barcode' => '111111111111',
            'status' => 'high',
            'user_id' => $this->managerA->id,
        ]);

        $this->productB = Product::create([
            'name' => 'Beta Premium Coffee 500g',
            'category_id' => $this->category->id,
            'quantity' => 25,
            'min_stock' => 5,
            'max_stock' => 50,
            'unit_price' => 350.00,
            'unit' => 'pack',
            'barcode' => '222222222222',
            'status' => 'high',
            'user_id' => $this->managerB->id,
        ]);
    }

    public function test_cashier_only_sees_products_of_their_own_store_manager_in_mobile_api(): void
    {
        // Cashier A requests products list via Mobile API
        Sanctum::actingAs($this->cashierA);
        $responseA = $this->getJson('/api/products');

        $responseA->assertStatus(200);
        $productsA = collect($responseA->json('data'))->pluck('name')->toArray();

        $this->assertContains('Alpha Special Rice 25kg', $productsA);
        $this->assertNotContains('Beta Premium Coffee 500g', $productsA);

        // Cashier B requests products list via Mobile API
        Sanctum::actingAs($this->cashierB);
        $responseB = $this->getJson('/api/products');

        $responseB->assertStatus(200);
        $productsB = collect($responseB->json('data'))->pluck('name')->toArray();

        $this->assertContains('Beta Premium Coffee 500g', $productsB);
        $this->assertNotContains('Alpha Special Rice 25kg', $productsB);

        // Admin sees all products
        Sanctum::actingAs($this->admin);
        $responseAdmin = $this->getJson('/api/products');

        $responseAdmin->assertStatus(200);
        $productsAdmin = collect($responseAdmin->json('data'))->pluck('name')->toArray();

        $this->assertContains('Alpha Special Rice 25kg', $productsAdmin);
        $this->assertContains('Beta Premium Coffee 500g', $productsAdmin);
    }

    public function test_cashier_only_sees_products_of_their_own_store_manager_in_web_pos(): void
    {
        // Cashier A visits web POS
        $responseA = $this->withSession([
            'user_id' => $this->cashierA->id,
            'user_role' => 'Cashier',
            'user_name' => $this->cashierA->name,
        ])->get('/pos');

        $responseA->assertStatus(200);
        $productsA = collect($responseA->viewData('page')['props']['products'])->pluck('name')->toArray();

        $this->assertContains('Alpha Special Rice 25kg', $productsA);
        $this->assertNotContains('Beta Premium Coffee 500g', $productsA);

        // Cashier B visits web POS
        $responseB = $this->withSession([
            'user_id' => $this->cashierB->id,
            'user_role' => 'Cashier',
            'user_name' => $this->cashierB->name,
        ])->get('/pos');

        $responseB->assertStatus(200);
        $productsB = collect($responseB->viewData('page')['props']['products'])->pluck('name')->toArray();

        $this->assertContains('Beta Premium Coffee 500g', $productsB);
        $this->assertNotContains('Alpha Special Rice 25kg', $productsB);
    }

    public function test_manager_only_sees_their_own_products_in_web_product_list(): void
    {
        // Manager A views products
        $responseA = $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
        ])->get('/products');

        $responseA->assertStatus(200);
        $productsA = collect($responseA->viewData('page')['props']['products'])->pluck('name')->toArray();

        $this->assertContains('Alpha Special Rice 25kg', $productsA);
        $this->assertNotContains('Beta Premium Coffee 500g', $productsA);

        // Manager B views products
        $responseB = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->get('/products');

        $responseB->assertStatus(200);
        $productsB = collect($responseB->viewData('page')['props']['products'])->pluck('name')->toArray();

        $this->assertContains('Beta Premium Coffee 500g', $productsB);
        $this->assertNotContains('Alpha Special Rice 25kg', $productsB);

        // Admin views products and sees both
        $responseAdmin = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
        ])->get('/products');

        $responseAdmin->assertStatus(200);
        $productsAdmin = collect($responseAdmin->viewData('page')['props']['products'])->pluck('name')->toArray();

        $this->assertContains('Alpha Special Rice 25kg', $productsAdmin);
        $this->assertContains('Beta Premium Coffee 500g', $productsAdmin);
    }

    public function test_manager_b_cannot_view_edit_update_or_delete_product_created_by_manager_a(): void
    {
        // Manager B attempts to view Product A
        $viewResponse = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->get("/products/{$this->productA->id}");

        $viewResponse->assertRedirect(route('products.index'));
        $viewResponse->assertSessionHasErrors(['error']);

        // Manager B attempts to edit Product A
        $editResponse = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->get("/products/{$this->productA->id}/edit");

        $editResponse->assertRedirect(route('products.index'));
        $editResponse->assertSessionHasErrors(['error']);

        // Manager B attempts to update Product A
        $updateResponse = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->put("/products/{$this->productA->id}", [
            'name' => 'Hacked Product Name',
            'category_id' => $this->category->id,
            'quantity' => 10,
            'unit_price' => 1000.00,
            'unit' => 'sack',
        ]);

        $updateResponse->assertRedirect(route('products.index'));
        $updateResponse->assertSessionHasErrors(['error']);
        $this->assertDatabaseHas('products', ['id' => $this->productA->id, 'name' => 'Alpha Special Rice 25kg']);

        // Manager B attempts to delete Product A
        $deleteResponse = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->delete("/products/{$this->productA->id}");

        $deleteResponse->assertRedirect(route('products.index'));
        $deleteResponse->assertSessionHasErrors(['error']);
        $this->assertDatabaseHas('products', ['id' => $this->productA->id]);

        // Manager A CAN update their own product
        $validUpdate = $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
        ])->put("/products/{$this->productA->id}", [
            'name' => 'Alpha Special Rice 25kg Updated',
            'category_id' => $this->category->id,
            'quantity' => 15,
            'unit_price' => 1250.00,
            'unit' => 'sack',
        ]);

        $validUpdate->assertRedirect(route('products.index'));
        $this->assertDatabaseHas('products', ['id' => $this->productA->id, 'name' => 'Alpha Special Rice 25kg Updated']);
    }

    public function test_cashier_cannot_checkout_product_from_another_store(): void
    {
        Sanctum::actingAs($this->cashierA);

        // Cashier A attempts to checkout Product B (which belongs to Store Beta)
        $crossResponse = $this->postJson('/api/pos/checkout', [
            'items' => [
                ['product_id' => $this->productB->id, 'quantity' => 1],
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 500.00,
        ]);

        $crossResponse->assertStatus(403);
        $this->productB->refresh();
        $this->assertEquals(25, $this->productB->quantity); // stock unchanged

        // Cashier A successfully checks out Product A (which belongs to Store Alpha)
        $validResponse = $this->postJson('/api/pos/checkout', [
            'items' => [
                ['product_id' => $this->productA->id, 'quantity' => 2],
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 3000.00,
        ]);

        $validResponse->assertStatus(201);
        $this->productA->refresh();
        $this->assertEquals(8, $this->productA->quantity); // 10 - 2 = 8
    }

    public function test_barcode_lookup_only_returns_product_from_same_store(): void
    {
        Sanctum::actingAs($this->cashierA);

        // Cashier A scans Product A barcode -> Found
        $responseFound = $this->getJson('/api/products/barcode/111111111111');

        $responseFound->assertStatus(200);
        $this->assertEquals('Alpha Special Rice 25kg', $responseFound->json('data.name'));

        // Cashier A scans Product B barcode -> Not Found (belongs to Store Beta)
        $responseNotFound = $this->getJson('/api/products/barcode/222222222222');

        $responseNotFound->assertStatus(404);
    }

    public function test_dashboard_metrics_only_count_products_for_managers_store(): void
    {
        // Manager A dashboard metrics
        $responseA = $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
        ])->get('/dashboard');

        $responseA->assertStatus(200);
        $this->assertEquals(10, $responseA->viewData('page')['props']['totalItems']);
        $this->assertEquals(12500.00, (float) $responseA->viewData('page')['props']['totalValue']);

        // Manager B dashboard metrics
        $responseB = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->get('/dashboard');

        $responseB->assertStatus(200);
        $this->assertEquals(25, $responseB->viewData('page')['props']['totalItems']);
        $this->assertEquals(8750.00, (float) $responseB->viewData('page')['props']['totalValue']);

        // Admin dashboard metrics (total of all stores: 10 + 25 = 35 items)
        $responseAdmin = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
        ])->get('/dashboard');

        $responseAdmin->assertStatus(200);
        $this->assertEquals(35, $responseAdmin->viewData('page')['props']['totalItems']);
        $this->assertEquals(21250.00, (float) $responseAdmin->viewData('page')['props']['totalValue']);
    }
}
