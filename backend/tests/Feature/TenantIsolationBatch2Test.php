<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Member;
use App\Models\Purchase;
use App\Models\PushToken;
use App\Models\Sale;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * PR B — tenant isolation, batch 2.
 *
 * Covers the audit's remaining cross-store holes after PR #2:
 * purchases (read + write), web stock movements, notifications,
 * category product lists, single-sale reads, Settings push tokens/stats,
 * dashboard staff activity, and unassigned (null-owner) products.
 */
class TenantIsolationBatch2Test extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $managerA;
    protected $cashierA;
    protected $managerB;
    protected $cashierB;
    protected $category;
    protected $productA; // store A, low stock
    protected $productB; // store B, low stock

    protected function setUp(): void
    {
        parent::setUp();

        $mk = fn (array $attrs) => User::factory()->create(array_merge([
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ], $attrs));

        $this->admin = $mk(['role' => 'Admin']);
        $this->managerA = $mk(['role' => 'Manager']);
        $this->managerB = $mk(['role' => 'Manager']);
        $this->cashierA = $mk(['role' => 'Cashier', 'created_by' => $this->managerA->id]);
        $this->cashierB = $mk(['role' => 'Cashier', 'created_by' => $this->managerB->id]);

        $this->category = Category::create(['name' => 'Snacks', 'description' => 'Shared category']);

        $this->productA = Product::create([
            'name' => 'Store A Chips',
            'category_id' => $this->category->id,
            'quantity' => 3,
            'min_stock' => 5,
            'max_stock' => 50,
            'unit_price' => 45.00,
            'unit' => 'bag',
            'barcode' => '480000000001',
            'status' => 'low',
            'user_id' => $this->managerA->id,
        ]);

        $this->productB = Product::create([
            'name' => 'Store B Soda',
            'category_id' => $this->category->id,
            'quantity' => 2,
            'min_stock' => 5,
            'max_stock' => 50,
            'unit_price' => 30.00,
            'unit' => 'can',
            'barcode' => '480000000002',
            'status' => 'low',
            'user_id' => $this->managerB->id,
        ]);
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('test-token')->plainTextToken;
    }

    private function apiAs(User $user)
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $this->tokenFor($user)]);
    }

    private function webAs(User $user)
    {
        return $this->withSession([
            'user_id' => $user->id,
            'user_role' => $user->role,
            'user_name' => $user->name,
        ]);
    }

    private function makePurchase(User $recorder, string $supplier): Purchase
    {
        return Purchase::create([
            'user_id' => $recorder->id,
            'supplier' => $supplier,
            'purchase_date' => now()->toDateString(),
            'other_costs' => 0,
            'total_cost' => 100.00,
        ]);
    }

    private function makeSale(User $cashier, ?int $memberId = null): Sale
    {
        $sale = Sale::create([
            'invoice_no' => 'POS-T' . $cashier->id . '-' . uniqid(),
            'user_id' => $cashier->id,
            'subtotal' => 45.00,
            'total_amount' => 45.00,
            'payment_method' => 'cash',
            'amount_tendered' => 45.00,
            'change_amount' => 0,
            'member_id' => $memberId,
            'status' => 'completed',
        ]);
        $sale->items()->create([
            'product_id' => $this->productA->id,
            'product_name' => $this->productA->name,
            'quantity' => 1,
            'unit_price' => 45.00,
            'subtotal' => 45.00,
        ]);
        return $sale;
    }

    // ---------- Purchases (API) ----------

    public function test_api_purchases_index_is_store_scoped(): void
    {
        $this->makePurchase($this->cashierA, 'Supplier Alpha');
        $this->makePurchase($this->managerB, 'Supplier Beta');

        $asB = $this->apiAs($this->managerB)->getJson('/api/purchases');
        $asB->assertStatus(200);
        $asB->assertJsonPath('meta.total', 1);
        $this->assertEquals('Supplier Beta', $asB->json('data.0.supplier'));

        $asAdmin = $this->apiAs($this->admin)->getJson('/api/purchases');
        $asAdmin->assertJsonPath('meta.total', 2);
    }

    public function test_api_purchase_store_rejects_cross_store_product(): void
    {
        $response = $this->apiAs($this->cashierB)->postJson('/api/purchases', [
            'purchase_date' => now()->toDateString(),
            'items' => [['product_id' => $this->productA->id, 'quantity' => 5, 'cost_per_unit' => 20]],
        ]);

        $response->assertStatus(403);
        $this->assertEquals(0, Purchase::count());
        $this->assertEquals(3, $this->productA->refresh()->quantity, 'Victim store stock must not move');
    }

    public function test_api_purchase_store_own_product_works(): void
    {
        $response = $this->apiAs($this->managerA)->postJson('/api/purchases', [
            'purchase_date' => now()->toDateString(),
            'supplier' => 'Own Supplier',
            'items' => [['product_id' => $this->productA->id, 'quantity' => 5, 'cost_per_unit' => 20]],
        ]);

        $response->assertStatus(201);
        $this->assertEquals(8, $this->productA->refresh()->quantity);
    }

    public function test_api_purchase_with_soft_deleted_product_is_422_not_500(): void
    {
        $this->productA->delete(); // soft delete

        $response = $this->apiAs($this->managerA)->postJson('/api/purchases', [
            'purchase_date' => now()->toDateString(),
            'items' => [['product_id' => $this->productA->id, 'quantity' => 5, 'cost_per_unit' => 20]],
        ]);

        $response->assertStatus(422);
        $this->assertEquals(0, Purchase::count());
    }

    // ---------- Web stock movements ----------

    public function test_web_bulk_intake_rejects_cross_store_product(): void
    {
        $response = $this->webAs($this->managerA)->post('/transactions', [
            'purchase_date' => now()->toDateString(),
            'items' => [['product_id' => $this->productB->id, 'quantity' => 5, 'cost_per_unit' => 10]],
        ]);

        $response->assertSessionHasErrors('items');
        $this->assertEquals(0, Purchase::count());
        $this->assertEquals(2, $this->productB->refresh()->quantity);
    }

    public function test_web_single_movement_rejects_cross_store_product(): void
    {
        $response = $this->webAs($this->managerA)->post('/transactions', [
            'product_id' => $this->productB->id,
            'type' => 'stock_in',
            'quantity' => 5,
        ]);

        $response->assertSessionHasErrors('product_id');
        $this->assertEquals(2, $this->productB->refresh()->quantity);
    }

    public function test_web_transaction_show_is_store_scoped(): void
    {
        $txB = Transaction::create([
            'product_id' => $this->productB->id,
            'user_id' => $this->cashierB->id,
            'type' => 'stock_in',
            'quantity' => 5,
        ]);

        $denied = $this->webAs($this->managerA)->get("/transactions/{$txB->id}");
        $denied->assertRedirect(route('transactions.index'));
        $denied->assertSessionHasErrors('error');

        $allowed = $this->webAs($this->managerB)->get("/transactions/{$txB->id}");
        $allowed->assertStatus(200);
    }

    public function test_web_transaction_destroy_reverses_stock_and_is_store_scoped(): void
    {
        // Store A: a stock_in of 5 was recorded; product now holds 8.
        $this->productA->update(['quantity' => 8]);
        $txA = Transaction::create([
            'product_id' => $this->productA->id,
            'user_id' => $this->cashierA->id,
            'type' => 'stock_in',
            'quantity' => 5,
        ]);

        $destroy = $this->webAs($this->managerA)->delete("/transactions/{$txA->id}");
        $destroy->assertRedirect(route('transactions.index'));
        $this->assertEquals(3, $this->productA->refresh()->quantity, 'Deleting a stock_in must take its units back out');
        $this->assertDatabaseMissing('transactions', ['id' => $txA->id]);

        // Store B's record cannot be deleted by store A's manager at all.
        $txB = Transaction::create([
            'product_id' => $this->productB->id,
            'user_id' => $this->cashierB->id,
            'type' => 'stock_out',
            'quantity' => 1,
        ]);
        $denied = $this->webAs($this->managerA)->delete("/transactions/{$txB->id}");
        $denied->assertSessionHasErrors('error');
        $this->assertDatabaseHas('transactions', ['id' => $txB->id]);
        $this->assertEquals(2, $this->productB->refresh()->quantity);
    }

    // ---------- Notifications & categories (API) ----------

    public function test_api_notifications_are_store_scoped(): void
    {
        $response = $this->apiAs($this->cashierA)->getJson('/api/notifications');
        $response->assertStatus(200);
        $names = collect($response->json('data.notifications'))->pluck('product_name');
        $this->assertTrue($names->contains('Store A Chips'));
        $this->assertFalse($names->contains('Store B Soda'), 'Other store low-stock products must not leak');

        $count = $this->apiAs($this->cashierA)->getJson('/api/notifications/count');
        $count->assertJsonPath('data.low_stock_count', 1);
    }

    public function test_api_category_show_and_counts_are_store_scoped(): void
    {
        $show = $this->apiAs($this->cashierA)->getJson("/api/categories/{$this->category->id}");
        $show->assertStatus(200);
        $names = collect($show->json('data.products'))->pluck('name');
        $this->assertEquals(['Store A Chips'], $names->all());

        $index = $this->apiAs($this->cashierA)->getJson('/api/categories');
        $cat = collect($index->json('data'))->firstWhere('id', $this->category->id);
        $this->assertEquals(1, $cat['products_count']);

        $adminIndex = $this->apiAs($this->admin)->getJson('/api/categories');
        $catAdmin = collect($adminIndex->json('data'))->firstWhere('id', $this->category->id);
        $this->assertEquals(2, $catAdmin['products_count']);
    }

    // ---------- Sale reads ----------

    public function test_web_sale_show_is_store_scoped(): void
    {
        $saleB = $this->makeSale($this->cashierB);

        $denied = $this->webAs($this->managerA)->getJson("/sales/{$saleB->id}");
        $denied->assertStatus(404);

        $allowed = $this->webAs($this->managerB)->getJson("/sales/{$saleB->id}");
        $allowed->assertStatus(200);
        $allowed->assertJsonPath('sale.id', $saleB->id);
    }

    public function test_api_sale_read_is_scoped_for_manager_and_member(): void
    {
        $memberUserA = User::factory()->create(['role' => 'Member', 'status' => 'Active', 'password' => bcrypt('password123')]);
        $memberA = Member::create([
            'name' => 'Member A',
            'status' => 'Active',
            'user_id' => $memberUserA->id,
            'created_by' => $this->managerA->id,
            'points_balance' => 0,
            'credit_balance' => 0,
            'total_points_earned' => 0,
        ]);
        $memberUserB = User::factory()->create(['role' => 'Member', 'status' => 'Active', 'password' => bcrypt('password123')]);
        Member::create([
            'name' => 'Member B',
            'status' => 'Active',
            'user_id' => $memberUserB->id,
            'created_by' => $this->managerB->id,
            'points_balance' => 0,
            'credit_balance' => 0,
            'total_points_earned' => 0,
        ]);

        $sale = $this->makeSale($this->cashierA, $memberA->id);

        $this->apiAs($this->managerB)->getJson("/api/pos/sales/{$sale->id}")->assertStatus(403);
        $this->apiAs($this->managerA)->getJson("/api/pos/sales/{$sale->id}")->assertStatus(200);
        $this->apiAs($memberUserB)->getJson("/api/pos/sales/{$sale->id}")->assertStatus(403);
        $this->apiAs($memberUserA)->getJson("/api/pos/sales/{$sale->id}")->assertStatus(200);
    }

    public function test_api_transaction_show_is_store_scoped_for_managers(): void
    {
        $txB = Transaction::create([
            'product_id' => $this->productB->id,
            'user_id' => $this->cashierB->id,
            'type' => 'stock_in',
            'quantity' => 5,
        ]);

        $this->apiAs($this->managerA)->getJson("/api/transactions/{$txB->id}")->assertStatus(403);
        $this->apiAs($this->managerB)->getJson("/api/transactions/{$txB->id}")->assertStatus(200);
    }

    // ---------- Settings & dashboard (web) ----------

    public function test_settings_index_is_store_scoped_for_managers(): void
    {
        PushToken::create(['user_id' => $this->cashierA->id, 'token' => 'token-a', 'is_active' => true]);
        PushToken::create(['user_id' => $this->cashierB->id, 'token' => 'token-b', 'is_active' => true]);

        $response = $this->webAs($this->managerA)->get('/settings');
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->has('pushDevices', 1)
            ->where('pushDevices.0.token', 'token-a')
            ->where('systemStats.total_users', 2)
            ->where('systemStats.total_products', 1)
        );

        $adminResponse = $this->webAs($this->admin)->get('/settings');
        $adminResponse->assertInertia(fn (Assert $page) => $page
            ->has('pushDevices', 2)
            ->where('systemStats.total_users', 5)
        );
    }

    public function test_dashboard_staff_activity_is_store_scoped_for_managers(): void
    {
        Transaction::create(['product_id' => $this->productA->id, 'user_id' => $this->cashierA->id, 'type' => 'stock_out', 'quantity' => 1]);
        Transaction::create(['product_id' => $this->productB->id, 'user_id' => $this->cashierB->id, 'type' => 'stock_out', 'quantity' => 1]);

        $response = $this->webAs($this->managerA)->get('/dashboard');
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->has('staffActivity', 1)
            ->where('staffActivity.0.user_id', $this->cashierA->id)
        );
    }

    // ---------- Unassigned (null-owner) products ----------

    public function test_unassigned_product_is_admin_only(): void
    {
        $orphan = Product::create([
            'name' => 'Orphan Product',
            'category_id' => $this->category->id,
            'quantity' => 10,
            'min_stock' => 1,
            'max_stock' => 20,
            'unit_price' => 10.00,
            'unit' => 'pc',
            'status' => 'high',
            'user_id' => null,
        ]);

        $this->assertFalse($orphan->belongsToStoreOf($this->managerA));
        $this->assertFalse($orphan->belongsToStoreOf($this->cashierA));
        $this->assertTrue($orphan->belongsToStoreOf($this->admin));

        // And checkout can no longer sell it from a store account.
        $checkout = $this->apiAs($this->cashierA)->postJson('/api/pos/checkout', [
            'items' => [['product_id' => $orphan->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'amount_tendered' => 10.00,
        ]);
        $checkout->assertStatus(403);
    }
}
