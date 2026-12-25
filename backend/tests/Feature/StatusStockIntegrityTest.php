<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * PR C — status & stock integrity.
 *
 * Product::updateStatus() only mutates the in-memory model. Six paths
 * called it without saving afterwards (or saved before calling it), so
 * the persisted status went stale while the quantity moved — low-stock
 * alerts and notification badges read the stale value. These tests assert
 * the DATABASE state after each flow, not just the response payload.
 * Also covers: row locking for API stock movements/audit, API-vs-web
 * product validation parity, member-account password minimum, and
 * Manager-only product delete on the API.
 */
class StatusStockIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $managerA;
    protected $cashierA;
    protected $category;
    protected $product; // qty 20, min 5, max 50 -> status 'medium'

    protected function setUp(): void
    {
        parent::setUp();

        $mk = fn (array $attrs) => User::factory()->create(array_merge([
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ], $attrs));

        $this->admin = $mk(['role' => 'Admin']);
        $this->managerA = $mk(['role' => 'Manager']);
        $this->cashierA = $mk(['role' => 'Cashier', 'created_by' => $this->managerA->id]);

        $this->category = Category::create(['name' => 'Snacks', 'description' => 'Test']);

        $this->product = Product::create([
            'name' => 'Status Chips',
            'category_id' => $this->category->id,
            'quantity' => 20,
            'min_stock' => 5,
            'max_stock' => 50,
            'unit_price' => 45.00,
            'unit' => 'bag',
            'barcode' => '480000000001',
            'status' => 'medium',
            'user_id' => $this->managerA->id,
        ]);
    }

    private function apiAs(User $user)
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $user->createToken('test-token')->plainTextToken]);
    }

    private function webAs(User $user)
    {
        return $this->withSession([
            'user_id' => $user->id,
            'user_role' => $user->role,
            'user_name' => $user->name,
        ]);
    }

    private function makeProduct(int $quantity, string $name): Product
    {
        return Product::create([
            'name' => $name,
            'category_id' => $this->category->id,
            'quantity' => $quantity,
            'min_stock' => 5,
            'max_stock' => 50,
            'unit_price' => 10.00,
            'unit' => 'pc',
            'status' => 'medium',
            'user_id' => $this->managerA->id,
        ]);
    }

    // ---------- updateStatus() persistence ----------

    public function test_api_product_update_persists_recomputed_status(): void
    {
        $response = $this->apiAs($this->managerA)->putJson("/api/products/{$this->product->id}", [
            'quantity' => 3,
        ]);
        $response->assertStatus(200);

        $fresh = $this->product->refresh();
        $this->assertEquals(3, $fresh->quantity);
        $this->assertEquals('low', $fresh->status, 'Status must be persisted, not just recomputed in memory');
    }

    public function test_web_product_update_persists_recomputed_status(): void
    {
        $response = $this->webAs($this->managerA)->put("/products/{$this->product->id}", [
            'name' => 'Status Chips',
            'category_id' => $this->category->id,
            'quantity' => 0,
            'unit_price' => 45.00,
            'unit' => 'bag',
            'min_stock' => 5,
            'max_stock' => 50,
            'barcode' => '480000000001',
        ]);
        $response->assertRedirect();

        $fresh = $this->product->refresh();
        $this->assertEquals(0, $fresh->quantity);
        $this->assertEquals('out', $fresh->status);
    }

    public function test_api_waste_persists_recomputed_status(): void
    {
        $p = $this->makeProduct(6, 'Waste Soda'); // 6 > min 5 -> medium

        $response = $this->apiAs($this->managerA)->postJson("/api/products/{$p->id}/waste", [
            'quantity' => 1,
            'reason' => 'Damaged packaging',
        ]);
        $response->assertStatus(200);

        $fresh = $p->refresh();
        $this->assertEquals(5, $fresh->quantity);
        $this->assertEquals('low', $fresh->status);
    }

    public function test_web_waste_persists_recomputed_status(): void
    {
        $p = $this->makeProduct(6, 'Waste Juice');

        $response = $this->webAs($this->managerA)->post("/products/{$p->id}/waste", [
            'quantity' => 1,
            'reason' => 'Expired',
        ]);
        $response->assertRedirect();

        $fresh = $p->refresh();
        $this->assertEquals(5, $fresh->quantity);
        $this->assertEquals('low', $fresh->status);
    }

    public function test_api_audit_persists_status_and_records_adjustment(): void
    {
        $response = $this->apiAs($this->managerA)->postJson("/api/products/{$this->product->id}/audit", [
            'physical_count' => 4,
        ]);
        $response->assertStatus(200);
        $response->assertJsonPath('data.discrepancy', -16);

        $fresh = $this->product->refresh();
        $this->assertEquals(4, $fresh->quantity);
        $this->assertEquals('low', $fresh->status);

        $this->assertDatabaseHas('transactions', [
            'product_id' => $this->product->id,
            'type' => 'stock_out',
            'quantity' => 16,
        ]);
    }

    public function test_api_audit_with_matching_count_writes_nothing(): void
    {
        $response = $this->apiAs($this->managerA)->postJson("/api/products/{$this->product->id}/audit", [
            'physical_count' => 20,
        ]);
        $response->assertStatus(200);
        $this->assertEquals(0, Transaction::count());
        $this->assertEquals('medium', $this->product->refresh()->status);
    }

    public function test_api_manual_stock_out_persists_recomputed_status(): void
    {
        $response = $this->apiAs($this->cashierA)->postJson('/api/transactions', [
            'product_id' => $this->product->id,
            'type' => 'stock_out',
            'quantity' => 16,
        ]);
        $response->assertStatus(201);

        $fresh = $this->product->refresh();
        $this->assertEquals(4, $fresh->quantity);
        $this->assertEquals('low', $fresh->status, 'API stock movements saved before updateStatus() — the new status was dropped');
    }

    public function test_api_manual_stock_out_beyond_stock_is_rejected(): void
    {
        $response = $this->apiAs($this->cashierA)->postJson('/api/transactions', [
            'product_id' => $this->product->id,
            'type' => 'stock_out',
            'quantity' => 25,
        ]);
        $response->assertStatus(400);
        $this->assertEquals(20, $this->product->refresh()->quantity);
        $this->assertEquals(0, Transaction::count());
    }

    // ---------- Validation parity (API now matches web bounds) ----------

    public function test_api_product_store_enforces_web_bounds(): void
    {
        $base = [
            'name' => 'Parity Widget',
            'category_id' => $this->category->id,
            'quantity' => 1,
            'unit_price' => 10.00,
            'unit' => 'pc',
        ];

        $this->apiAs($this->managerA)->postJson('/api/products', array_merge($base, ['min_stock' => -5]))
            ->assertStatus(422);
        $this->apiAs($this->managerA)->postJson('/api/products', array_merge($base, ['max_stock' => 0]))
            ->assertStatus(422);
        $this->apiAs($this->managerA)->postJson('/api/products', array_merge($base, ['unit_price' => 1000000.00]))
            ->assertStatus(422);
        $this->apiAs($this->managerA)->postJson('/api/products', array_merge($base, ['min_stock' => 10, 'max_stock' => 5]))
            ->assertStatus(422);

        $this->apiAs($this->managerA)->postJson('/api/products', $base)
            ->assertStatus(201);
    }

    public function test_api_product_update_enforces_web_bounds(): void
    {
        // Merged-values check: min 60 against the product's existing max 50.
        $this->apiAs($this->managerA)->putJson("/api/products/{$this->product->id}", ['min_stock' => 60])
            ->assertStatus(422);
        $this->apiAs($this->managerA)->putJson("/api/products/{$this->product->id}", ['max_stock' => 0])
            ->assertStatus(422);
        $this->apiAs($this->managerA)->putJson("/api/products/{$this->product->id}", ['unit_price' => -1])
            ->assertStatus(422);

        $this->assertEquals(5, $this->product->refresh()->min_stock, 'Rejected updates must not persist');
    }

    // ---------- Password parity ----------

    public function test_web_member_account_password_minimum_is_eight(): void
    {
        $response = $this->webAs($this->managerA)->post('/members', [
            'name' => 'Short Pass Member',
            'email' => 'shortpass@example.com',
            'password' => 'short7',
        ]);
        $response->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'shortpass@example.com']);

        $ok = $this->webAs($this->managerA)->post('/members', [
            'name' => 'Proper Member',
            'email' => 'proper@example.com',
            'password' => 'password123',
        ]);
        $ok->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'proper@example.com']);
    }

    // ---------- Product delete role alignment ----------

    public function test_api_product_delete_is_manager_only(): void
    {
        $denied = $this->apiAs($this->admin)->deleteJson("/api/products/{$this->product->id}");
        $denied->assertStatus(403);
        $this->assertDatabaseHas('products', ['id' => $this->product->id, 'deleted_at' => null]);

        $allowed = $this->apiAs($this->managerA)->deleteJson("/api/products/{$this->product->id}");
        $allowed->assertStatus(200);
        $this->assertSoftDeleted('products', ['id' => $this->product->id]);
    }
}
