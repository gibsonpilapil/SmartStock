<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoreNameTenantTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $managerA;
    protected User $managerB;
    protected User $cashierA;
    protected User $cashierB;
    protected Category $category;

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
            'name' => 'Manager Alpha',
            'email' => 'manager.a@smart.stock',
            'role' => 'Manager',
            'status' => 'Active',
            'store_name' => 'Barangay Alpha SLP Mart',
            'created_by' => $this->admin->id,
            'password' => bcrypt('password123'),
        ]);

        $this->managerB = User::factory()->create([
            'name' => 'Manager Beta',
            'email' => 'manager.b@smart.stock',
            'role' => 'Manager',
            'status' => 'Active',
            'store_name' => null,
            'created_by' => $this->admin->id,
            'password' => bcrypt('password123'),
        ]);

        $this->cashierA = User::factory()->create([
            'name' => 'Cashier Alpha',
            'email' => 'cashier.a@store.com',
            'role' => 'Cashier',
            'status' => 'Active',
            'store_name' => null,
            'created_by' => $this->managerA->id,
            'password' => bcrypt('password123'),
        ]);

        $this->cashierB = User::factory()->create([
            'name' => 'Cashier Beta',
            'email' => 'cashier.b@store.com',
            'role' => 'Cashier',
            'status' => 'Active',
            'store_name' => null,
            'created_by' => $this->managerB->id,
            'password' => bcrypt('password123'),
        ]);

        $this->category = Category::create([
            'name' => 'General Merchandise',
            'description' => 'Household and retail items',
        ]);
    }

    /**
     * Test 1: Admin can set store_name when provisioning a Manager account.
     */
    public function test_admin_can_set_store_name_when_creating_manager(): void
    {
        // Admin creates a manager with custom store name
        $response = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
        ])->post('/members', [
            'name' => 'Manager Gamma',
            'email' => 'manager.gamma@test.com',
            'password' => 'password123',
            'role' => 'Manager',
            'status' => 'Active',
            'store_name' => 'Gamma Community Store',
        ]);

        $response->assertRedirect(route('members.index'));

        $managerGamma = User::where('email', 'manager.gamma@test.com')->first();
        $this->assertNotNull($managerGamma);
        $this->assertEquals('Manager', $managerGamma->role);
        $this->assertEquals('Gamma Community Store', $managerGamma->store_name);
        $this->assertEquals('Gamma Community Store', $managerGamma->getStoreName());

        // When creating a Cashier, store_name should not be persisted directly on the Cashier user
        $responseCashier = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
        ])->post('/members', [
            'name' => 'Cashier Gamma',
            'email' => 'cashier.gamma@test.com',
            'password' => 'password123',
            'role' => 'Cashier',
            'status' => 'Active',
            'store_name' => 'Ignored Store Name',
        ]);

        $responseCashier->assertRedirect(route('members.index'));
        $cashierGamma = User::where('email', 'cashier.gamma@test.com')->first();
        $this->assertNotNull($cashierGamma);
        $this->assertNull($cashierGamma->store_name);
    }

    /**
     * Test 2: Manager can update their store_name in Settings.
     */
    public function test_manager_can_update_store_name_in_settings(): void
    {
        // Manager B initially has no store name set
        $this->assertNull($this->managerB->store_name);
        $this->assertEquals('SmartStock', $this->managerB->getStoreName());

        // Manager B views Settings
        $responseView = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->get('/settings');

        $responseView->assertStatus(200);

        // Manager B updates store name via Settings PUT
        $responseUpdate = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->put('/settings', [
            'display_name' => 'Manager Beta Updated',
            'email' => $this->managerB->email,
            'store_name' => 'Store Beta Express',
            'low_stock_threshold' => 15,
            'session_timeout' => 45,
        ]);

        $responseUpdate->assertSessionHasNoErrors();

        $this->managerB->refresh();
        $this->assertEquals('Manager Beta Updated', $this->managerB->name);
        $this->assertEquals('Store Beta Express', $this->managerB->store_name);
        $this->assertEquals('Store Beta Express', $this->managerB->getStoreName());
    }

    /**
     * Test 3: Cashier inherits their Manager's store name via API (/api/login & /api/me).
     */
    public function test_cashier_inherits_managers_store_name_via_api(): void
    {
        // 1. Cashier A under Manager A ('Barangay Alpha SLP Mart') logs in via /api/login
        $loginResponseA = $this->postJson('/api/login', [
            'email' => $this->cashierA->email,
            'password' => 'password123',
        ]);

        $loginResponseA->assertStatus(200);
        $loginResponseA->assertJsonPath('data.user.store_name', 'Barangay Alpha SLP Mart');

        // 2. Cashier A calls /api/me with Sanctum authentication
        Sanctum::actingAs($this->cashierA);

        $meResponseA = $this->getJson('/api/me');
        $meResponseA->assertStatus(200);
        $meResponseA->assertJsonPath('data.store_name', 'Barangay Alpha SLP Mart');

        // 3. Cashier B under Manager B (no custom store_name set) falls back to 'SmartStock'
        Sanctum::actingAs($this->cashierB);

        $meResponseB = $this->getJson('/api/me');
        $meResponseB->assertStatus(200);
        $meResponseB->assertJsonPath('data.store_name', 'SmartStock');

        // 4. Update Manager B's store name and assert Cashier B immediately inherits the new name
        $this->managerB->update(['store_name' => 'Store Beta Express']);

        Sanctum::actingAs($this->cashierB->fresh());

        $meResponseBUpdated = $this->getJson('/api/me');
        $meResponseBUpdated->assertStatus(200);
        $meResponseBUpdated->assertJsonPath('data.store_name', 'Store Beta Express');

        // 5. Verify Admin getStoreName fallback
        $this->assertEquals('SmartStock Central', $this->admin->getStoreName());
    }

    /**
     * Test 4: POS checkout records the acting cashier's store name on sales invoice.
     */
    public function test_pos_checkout_records_store_name_on_sale_invoice(): void
    {
        // Product assigned to Manager A's store
        $productA = Product::create([
            'name' => 'Alpha Premium Sugar 1kg',
            'category_id' => $this->category->id,
            'quantity' => 25,
            'min_stock' => 5,
            'max_stock' => 50,
            'unit_price' => 60.00,
            'unit' => 'pack',
            'barcode' => '480011223344',
            'status' => 'high',
            'user_id' => $this->managerA->id,
        ]);

        // Cashier A processes checkout via Sanctum API
        Sanctum::actingAs($this->cashierA);

        $responseA = $this->postJson('/api/pos/checkout', [
            'items' => [
                ['product_id' => $productA->id, 'quantity' => 2], // 2 * 60 = 120
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 150.00,
        ]);

        $responseA->assertStatus(201);
        $responseA->assertJsonPath('data.store_name', 'Barangay Alpha SLP Mart');

        $saleId = $responseA->json('data.id');
        $sale = Sale::find($saleId);

        $this->assertNotNull($sale);
        $this->assertEquals('Barangay Alpha SLP Mart', $sale->store_name);
        $this->assertEquals(120.00, $sale->total_amount);
        $this->assertEquals(150.00, $sale->amount_tendered);
        $this->assertEquals(30.00, $sale->change_amount);

        // Check thermal receipt endpoint reflects the recorded store name
        $receiptResponse = $this->withSession([
            'user_id' => $this->cashierA->id,
            'user_role' => 'Cashier',
        ])->getJson("/pos/receipt/{$sale->id}");

        $receiptResponse->assertStatus(200);
        $receiptResponse->assertJsonPath('sale.store_name', 'Barangay Alpha SLP Mart');

        // Test fallback on checkout when store_name is null
        $this->flushSession();

        $productB = Product::create([
            'name' => 'Beta Instant Coffee 100g',
            'category_id' => $this->category->id,
            'quantity' => 20,
            'min_stock' => 5,
            'max_stock' => 50,
            'unit_price' => 75.00,
            'unit' => 'jar',
            'barcode' => '480055667788',
            'status' => 'high',
            'user_id' => $this->managerB->id,
        ]);

        Sanctum::actingAs($this->cashierB);

        $responseB = $this->postJson('/api/pos/checkout', [
            'items' => [
                ['product_id' => $productB->id, 'quantity' => 1], // 1 * 75 = 75
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 100.00,
        ]);

        $responseB->assertStatus(201);
        $responseB->assertJsonPath('data.store_name', 'SmartStock');

        $saleBId = $responseB->json('data.id');
        $saleB = Sale::find($saleBId);
        $this->assertEquals('SmartStock', $saleB->store_name);
    }
}
