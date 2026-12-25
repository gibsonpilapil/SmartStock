<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Member;
use App\Models\MemberPointTransaction;
use App\Models\Sale;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * PR A — POS money integrity.
 *
 * Covers the audit findings:
 *  - voiding a sale did not reverse member points / store credit
 *  - voiding had no store scoping (any Manager could void any store's sale)
 *  - percentage discount_rate had no upper bound (₱0 sales)
 *  - duplicate cart lines oversold (per-line check before deduction)
 */
class PosMoneyIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $manager;   // store A
    protected $cashier;   // store A
    protected $managerB;  // store B
    protected $cashierB;  // store B
    protected $category;
    protected $product;   // store A, ₱45, qty 20

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'Admin',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->manager = User::factory()->create([
            'role' => 'Manager',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->managerB = User::factory()->create([
            'role' => 'Manager',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->cashier = User::factory()->create([
            'role' => 'Cashier',
            'status' => 'Active',
            'created_by' => $this->manager->id,
            'password' => bcrypt('password123'),
        ]);

        $this->cashierB = User::factory()->create([
            'role' => 'Cashier',
            'status' => 'Active',
            'created_by' => $this->managerB->id,
            'password' => bcrypt('password123'),
        ]);

        $this->category = Category::create([
            'name' => 'Snacks',
            'description' => 'Crisps and snacks',
        ]);

        $this->product = Product::create([
            'name' => 'Potato Chips 100g',
            'category_id' => $this->category->id,
            'quantity' => 20,
            'min_stock' => 5,
            'max_stock' => 50,
            'unit_price' => 45.00,
            'unit' => 'bag',
            'barcode' => '480009988771',
            'status' => 'high',
            'user_id' => $this->manager->id,
        ]);
    }

    private function checkoutAs(User $cashier, array $payload)
    {
        $token = $cashier->createToken('test-token')->plainTextToken;

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/pos/checkout', $payload);
    }

    private function voidAsManager(User $manager, Sale $sale)
    {
        return $this->withSession([
            'user_id' => $manager->id,
            'user_role' => 'Manager',
        ])->postJson("/pos/{$sale->id}/void");
    }

    public function test_void_reverses_member_points_and_refunds_credit(): void
    {
        $member = Member::create([
            'name' => 'Loyalty Member',
            'status' => 'Active',
            'created_by' => $this->manager->id,
            'points_balance' => 0,
            'credit_balance' => 50.00,
            'total_points_earned' => 0,
        ]);

        // Subtotal 2 × ₱45 = ₱90. Credit ₱50 applies → payable ₱40,
        // points earned = 40 (1 pt per ₱1 of the post-credit total).
        $response = $this->checkoutAs($this->cashier, [
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payment_method' => 'cash',
            'amount_tendered' => 40.00,
            'member_id' => $member->id,
        ]);
        $response->assertStatus(201);

        $sale = Sale::first();
        $this->assertEquals(50.00, (float) $sale->credit_used);

        $member->refresh();
        $this->assertEquals(0.00, (float) $member->credit_balance);
        $this->assertEquals(40, $member->points_balance);
        $this->assertEquals(40, $member->total_points_earned);
        $this->assertEquals(18, $this->product->refresh()->quantity);

        // Void it as the store's manager.
        $void = $this->voidAsManager($this->manager, $sale);
        $void->assertStatus(200);
        $void->assertJsonPath('success', true);

        $member->refresh();
        $this->assertEquals(0, $member->points_balance, 'Earned points must be clawed back on void');
        $this->assertEquals(0, $member->total_points_earned);
        $this->assertEquals(50.00, (float) $member->credit_balance, 'Spent credit must be refunded on void');
        $this->assertEquals(20, $this->product->refresh()->quantity, 'Stock must be restored');

        $this->assertDatabaseHas('member_point_transactions', [
            'member_id' => $member->id,
            'type' => 'void_reversal',
            'points' => 40,
            'reference' => $sale->invoice_no,
        ]);
        $reversal = MemberPointTransaction::where('type', 'void_reversal')->first();
        $this->assertEquals(50.00, (float) $reversal->value);
    }

    public function test_void_points_clawback_is_capped_at_current_balance(): void
    {
        $member = Member::create([
            'name' => 'Spender Member',
            'status' => 'Active',
            'created_by' => $this->manager->id,
            'points_balance' => 0,
            'credit_balance' => 0,
            'total_points_earned' => 0,
        ]);

        // Earn 90 points from a ₱90 sale.
        $response = $this->checkoutAs($this->cashier, [
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payment_method' => 'cash',
            'amount_tendered' => 90.00,
            'member_id' => $member->id,
        ]);
        $response->assertStatus(201);
        $sale = Sale::first();

        // The member has since spent most of the points; only 10 remain.
        $member->update(['points_balance' => 10]);

        $void = $this->voidAsManager($this->manager, $sale);
        $void->assertStatus(200);

        $member->refresh();
        $this->assertEquals(0, $member->points_balance, 'Balance floors at 0, never negative');
        $this->assertEquals(0, $member->total_points_earned);

        $this->assertDatabaseHas('member_point_transactions', [
            'member_id' => $member->id,
            'type' => 'void_reversal',
            'points' => 10,
            'reference' => $sale->invoice_no,
        ]);
    }

    public function test_manager_cannot_void_another_stores_sale_but_admin_can(): void
    {
        // A completed sale rung up by store B's cashier. (Created directly:
        // store B's cashier cannot check out store A's product, and the
        // void scoping is what is under test here.)
        $sale = Sale::create([
            'invoice_no' => 'POS-TEST-B-0001',
            'user_id' => $this->cashierB->id,
            'subtotal' => 45.00,
            'total_amount' => 45.00,
            'payment_method' => 'cash',
            'amount_tendered' => 45.00,
            'change_amount' => 0,
            'status' => 'completed',
        ]);
        $sale->items()->create([
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'quantity' => 1,
            'unit_price' => 45.00,
            'subtotal' => 45.00,
        ]);

        // Store A's manager must be refused.
        $void = $this->voidAsManager($this->manager, $sale);
        $void->assertStatus(403);
        $this->assertEquals('completed', $sale->refresh()->status);

        // Admin may void any store's sale.
        $adminVoid = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
        ])->postJson("/pos/{$sale->id}/void");
        $adminVoid->assertStatus(200);
        $this->assertEquals('voided', $sale->refresh()->status);
    }

    public function test_percentage_discount_above_100_is_rejected(): void
    {
        $response = $this->checkoutAs($this->cashier, [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'discount_type' => 'percentage',
            'discount_rate' => 150,
            'amount_tendered' => 0,
        ]);

        $response->assertStatus(422);
        $this->assertEquals(0, Sale::count(), 'No sale may be created');
        $this->assertEquals(20, $this->product->refresh()->quantity, 'No stock may move');
    }

    public function test_percentage_discount_of_exactly_100_is_allowed(): void
    {
        $response = $this->checkoutAs($this->cashier, [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'discount_type' => 'percentage',
            'discount_rate' => 100,
            'amount_tendered' => 0,
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.total_amount', '0.00');
        $this->assertEquals(19, $this->product->refresh()->quantity);
    }

    public function test_duplicate_cart_lines_cannot_oversell(): void
    {
        // Stock is 20; two lines of 12 for the same product must not pass
        // as 12 + 12 against the same starting quantity.
        $response = $this->checkoutAs($this->cashier, [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 12],
                ['product_id' => $this->product->id, 'quantity' => 12],
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 2000.00,
        ]);

        $response->assertStatus(422);
        $this->assertEquals(0, Sale::count());
        $this->assertEquals(20, $this->product->refresh()->quantity);
    }

    public function test_duplicate_cart_lines_within_stock_merge_to_one_line(): void
    {
        $response = $this->checkoutAs($this->cashier, [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 3],
                ['product_id' => $this->product->id, 'quantity' => 4],
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 315.00,
        ]);

        $response->assertStatus(201);

        $sale = Sale::first();
        $this->assertEquals(1, $sale->items()->count(), 'Duplicate lines merge into a single sale item');
        $this->assertEquals(7, $sale->items()->first()->quantity);
        $this->assertEquals(13, $this->product->refresh()->quantity);

        $this->assertEquals(1, Transaction::where('type', 'stock_out')
            ->where('product_id', $this->product->id)
            ->count(), 'Exactly one stock_out ledger entry');
        $this->assertDatabaseHas('transactions', [
            'product_id' => $this->product->id,
            'type' => 'stock_out',
            'quantity' => 7,
        ]);
    }

    public function test_void_without_member_still_restores_stock(): void
    {
        $response = $this->checkoutAs($this->cashier, [
            'items' => [['product_id' => $this->product->id, 'quantity' => 5]],
            'payment_method' => 'cash',
            'amount_tendered' => 225.00,
        ]);
        $response->assertStatus(201);
        $sale = Sale::first();
        $this->assertEquals(15, $this->product->refresh()->quantity);

        $void = $this->voidAsManager($this->manager, $sale);
        $void->assertStatus(200);

        $this->assertEquals(20, $this->product->refresh()->quantity);
        $this->assertEquals('voided', $sale->refresh()->status);
        $this->assertEquals(0, MemberPointTransaction::count(), 'No member ledger entries for a walk-in sale');
    }
}
