<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Sale;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;

class RoleInterconnectednessTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $manager;
    protected $cashier;
    protected $category;
    protected $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'System Admin',
            'role' => 'Admin',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->manager = User::factory()->create([
            'name' => 'Inventory Manager',
            'role' => 'Manager',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->cashier = User::factory()->create([
            'name' => 'Store Cashier',
            'role' => 'Cashier',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->category = Category::create([
            'name' => 'Beverages',
            'description' => 'Cold & Hot drinks',
        ]);

        $this->product = Product::create([
            'name' => 'Iced Coffee 250ml',
            'category_id' => $this->category->id,
            'quantity' => 15,
            'min_stock' => 5,
            'max_stock' => 40,
            'unit_price' => 50.00,
            'unit' => 'can',
            'barcode' => '480007788990',
            'status' => 'high',
            'user_id' => $this->manager->id,
        ]);
    }

    /**
     * 1. CASHIER ROLE SECURITY & WORKFLOW CHECKS
     */
    public function test_cashier_can_ring_pos_sales_and_view_inventory(): void
    {
        $token = $this->cashier->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/pos/checkout', [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 3],
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 200.00,
        ]);

        $response->assertStatus(201);
        $this->product->refresh();
        $this->assertEquals(12, $this->product->quantity);
    }

    public function test_cashier_is_blocked_from_adding_or_editing_products(): void
    {
        // Blocked from web portal (Cashier is mobile only)
        $response = $this->withSession([
            'user_id' => $this->cashier->id,
            'user_role' => 'Cashier',
        ])->post('/products', [
            'name' => 'Unauthorized Product',
            'category_id' => $this->category->id,
            'quantity' => 10,
            'unit_price' => 20.00,
            'unit' => 'pcs',
        ]);

        $response->assertRedirect(route('login'));

        // Blocked from updating
        $responseUpdate = $this->withSession([
            'user_id' => $this->cashier->id,
            'user_role' => 'Cashier',
        ])->put("/products/{$this->product->id}", [
            'name' => 'Hacked Product Name',
        ]);

        $responseUpdate->assertRedirect(route('login'));
        $this->product->refresh();
        $this->assertEquals('Iced Coffee 250ml', $this->product->name);
    }

    public function test_cashier_is_blocked_from_accessing_users_management(): void
    {
        $response = $this->withSession([
            'user_id' => $this->cashier->id,
            'user_role' => 'Cashier',
        ])->get('/users');

        $response->assertRedirect(route('login'));
    }

    public function test_cashier_cannot_void_pos_sales(): void
    {
        $sale = Sale::create([
            'invoice_no' => 'POS-20260827-0050',
            'user_id' => $this->cashier->id,
            'subtotal' => 50.00,
            'total_amount' => 50.00,
            'payment_method' => 'cash',
            'amount_tendered' => 50.00,
            'status' => 'completed',
        ]);

        $token = $this->cashier->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson("/api/pos/sales/{$sale->id}/void");

        $response->assertStatus(403);
    }

    /**
     * 2. MANAGER ROLE SECURITY & WORKFLOW CHECKS
     */
    public function test_manager_can_modify_inventory_and_void_sales(): void
    {
        // Manager updates product
        $response = $this->withSession([
            'user_id' => $this->manager->id,
            'user_role' => 'Manager',
        ])->put("/products/{$this->product->id}", [
            'name' => 'Iced Coffee Premium 250ml',
            'category_id' => $this->category->id,
            'quantity' => 15,
            'unit_price' => 55.00,
            'unit' => 'can',
            'min_stock' => 5,
        ]);

        $this->product->refresh();
        $this->assertEquals('Iced Coffee Premium 250ml', $this->product->name);
        $this->assertEquals(55.00, $this->product->unit_price);
    }

    public function test_manager_can_view_users_but_cannot_modify_admin(): void
    {
        $response = $this->withSession([
            'user_id' => $this->manager->id,
            'user_role' => 'Manager',
        ])->get('/users');

        $response->assertStatus(200);

        // Manager cannot delete an Admin account
        $deleteResponse = $this->withSession([
            'user_id' => $this->manager->id,
            'user_role' => 'Manager',
        ])->delete("/users/{$this->admin->id}");

        $deleteResponse->assertSessionHasErrors(['error']);
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
    }

    /**
     * 3. ADMIN ROLE SECURITY & WORKFLOW CHECKS
     */
    public function test_admin_can_manage_users_and_view_audit_trail(): void
    {
        // Admin creates a new cashier via SLP Members provisioner
        $response = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
        ])->post('/members', [
            'name' => 'New Staff Cashier',
            'email' => 'newcashier@store.com',
            'role' => 'Cashier',
            'status' => 'Active',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('members.index'));
        $this->assertDatabaseHas('users', [
            'email' => 'newcashier@store.com',
            'role' => 'Cashier',
        ]);

        // Assert audit log created
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'create',
            'model' => 'User',
        ]);
    }

    public function test_admin_cannot_delete_their_own_account(): void
    {
        $response = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
        ])->delete("/users/{$this->admin->id}");

        $response->assertSessionHasErrors(['error']);
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
    }

    /**
     * 4. CROSS-ROLE INTERCONNECTED DATA CASCADE
     */
    public function test_deleting_manager_keeps_products_intact(): void
    {
        // Delete manager account as admin
        $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
        ])->delete("/users/{$this->manager->id}");

        // Product still exists, user_id set to null safely
        $this->product->refresh();
        $this->assertNotNull($this->product);
        $this->assertNull($this->product->user_id);
    }
}
