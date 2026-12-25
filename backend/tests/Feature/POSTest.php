<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Sale;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;

class POSTest extends TestCase
{
    use RefreshDatabase;

    protected $cashier;
    protected $manager;
    protected $category;
    protected $product1;
    protected $product2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cashier = User::factory()->create([
            'role' => 'Cashier',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->manager = User::factory()->create([
            'role' => 'Manager',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->category = Category::create([
            'name' => 'Snacks',
            'description' => 'Crisps and snacks',
        ]);

        $this->product1 = Product::create([
            'name' => 'Potato Chips 100g',
            'category_id' => $this->category->id,
            'quantity' => 20,
            'min_stock' => 5,
            'max_stock' => 50,
            'unit_price' => 45.00,
            'unit' => 'bag',
            'barcode' => '480009988771',
            'status' => 'high',
            'user_id' => $this->cashier->id,
        ]);

        $this->product2 = Product::create([
            'name' => 'Soda Can 330ml',
            'category_id' => $this->category->id,
            'quantity' => 10,
            'min_stock' => 5,
            'max_stock' => 30,
            'unit_price' => 30.00,
            'unit' => 'can',
            'barcode' => '480009988772',
            'status' => 'high',
            'user_id' => $this->cashier->id,
        ]);
    }

    public function test_pos_cashier_api_checkout_with_cash_and_stock_deduction(): void
    {
        $token = $this->cashier->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/pos/checkout', [
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 2], // 2 * 45 = 90
                ['product_id' => $this->product2->id, 'quantity' => 1], // 1 * 30 = 30 -> Subtotal = 120
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 150.00,
        ]);

        $response->assertStatus(201);

        $sale = Sale::first();
        $this->assertNotNull($sale);
        $this->assertEquals(120.00, $sale->subtotal);
        $this->assertEquals(120.00, $sale->total_amount);
        $this->assertEquals(150.00, $sale->amount_tendered);
        $this->assertEquals(30.00, $sale->change_amount);
        $this->assertEquals(2, $sale->items()->count());

        // Assert stock deducted
        $this->product1->refresh();
        $this->product2->refresh();
        $this->assertEquals(18, $this->product1->quantity);
        $this->assertEquals(9, $this->product2->quantity);

        // Assert transactions table logs
        $this->assertDatabaseHas('transactions', [
            'product_id' => $this->product1->id,
            'type' => 'stock_out',
            'quantity' => 2,
        ]);
    }

    public function test_pos_checkout_with_senior_pwd_20_percent_discount(): void
    {
        $token = $this->cashier->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/pos/checkout', [
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 2], // 90
            ],
            'payment_method' => 'cash',
            'discount_type' => 'senior_pwd',
            'customer_id_no' => 'SENIOR-12345',
            'amount_tendered' => 100.00,
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.subtotal', '90.00');
        $response->assertJsonPath('data.discount_amount', '18.00'); // 20% of 90
        $response->assertJsonPath('data.total_amount', '72.00');    // 90 - 18
        $response->assertJsonPath('data.change_amount', '28.00');   // 100 - 72
        $response->assertJsonPath('data.customer_id_no', 'SENIOR-12345');
    }

    public function test_pos_checkout_fails_if_insufficient_stock(): void
    {
        $token = $this->cashier->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/pos/checkout', [
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 500], // Only 20 in stock
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 50000.00,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
    }

    public function test_pos_checkout_with_member_store_credit(): void
    {
        $member = \App\Models\Member::create([
            'name' => 'Syuji',
            'status' => 'Active',
            'points_balance' => 0,
            'credit_balance' => 7.50,
            'total_points_earned' => 0,
        ]);

        $token = $this->cashier->createToken('test-token')->plainTextToken;

        // Subtotal: 2 * 45 = 90.00
        // Credit: 7.50
        // Total payable: 82.50
        // Tendered: 100.00 cash
        // Expected change: 17.50
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/pos/checkout', [
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 2],
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 100.00,
            'member_id' => $member->id,
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.subtotal', '90.00');
        $response->assertJsonPath('data.total_amount', '82.50');
        $response->assertJsonPath('data.amount_tendered', '100.00');
        $response->assertJsonPath('data.change_amount', '17.50');

        $member->refresh();
        $this->assertEquals(0.00, (float) $member->credit_balance);
        $this->assertEquals(82, $member->points_balance);
        $this->assertEquals(82, $member->total_points_earned);

        $this->assertDatabaseHas('member_point_transactions', [
            'member_id' => $member->id,
            'type' => 'earn',
            'points' => 82,
        ]);
    }

    public function test_pos_checkout_with_member_store_credit_exact_cash(): void
    {
        $member = \App\Models\Member::create([
            'name' => 'Syuji Exact',
            'status' => 'Active',
            'points_balance' => 0,
            'credit_balance' => 7.50,
            'total_points_earned' => 0,
        ]);

        $token = $this->cashier->createToken('test-token')->plainTextToken;

        // Subtotal: 90.00, Credit: 7.50, Payable: 82.50. Tender exact 82.50
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/pos/checkout', [
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 2],
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 82.50,
            'member_id' => $member->id,
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.total_amount', '82.50');
        $response->assertJsonPath('data.amount_tendered', '82.50');
        $response->assertJsonPath('data.change_amount', '0.00');
    }

    public function test_manager_can_void_sale_and_restore_inventory(): void
    {
        // The sale must belong to the manager's store: link the cashier to
        // the manager (voiding is store-scoped — see PosMoneyIntegrityTest).
        $this->cashier->update(['created_by' => $this->manager->id]);

        // 1. Create a sale
        $sale = Sale::create([
            'invoice_no' => 'POS-20260827-9999',
            'user_id' => $this->cashier->id,
            'subtotal' => 45.00,
            'total_amount' => 45.00,
            'payment_method' => 'cash',
            'amount_tendered' => 50.00,
            'change_amount' => 5.00,
            'status' => 'completed',
        ]);

        $sale->items()->create([
            'product_id' => $this->product1->id,
            'product_name' => $this->product1->name,
            'quantity' => 5,
            'unit_price' => 45.00,
            'subtotal' => 225.00,
        ]);

        $this->product1->quantity -= 5;
        $this->product1->save();
        $this->assertEquals(15, $this->product1->quantity);

        // 2. Void sale as Manager
        $response = $this->withSession([
            'user_id' => $this->manager->id,
            'user_role' => 'Manager',
        ])->postJson("/pos/{$sale->id}/void");

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);

        // Assert stock restored
        $this->product1->refresh();
        $this->assertEquals(20, $this->product1->quantity);

        // Assert sale status is voided
        $sale->refresh();
        $this->assertEquals('voided', $sale->status);
    }
}
