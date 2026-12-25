<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * PR A step 2 (shipped with PR H) — Senior/PWD discount documentation.
 *
 * The 20% statutory discount requires the customer's name AND ID number
 * on the sale record. The mobile POS inline checkout used to send an
 * optional ID only (no name at all), recording undocumented discounts;
 * both app flows now collect both, and checkout validation requires
 * them whenever discount_type is senior_pwd.
 */
class PosSeniorDiscountTest extends TestCase
{
    use RefreshDatabase;

    protected $manager;
    protected $cashier;
    protected $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->create([
            'role' => 'Manager', 'status' => 'Active', 'password' => bcrypt('password123'),
        ]);
        $this->cashier = User::factory()->create([
            'role' => 'Cashier', 'status' => 'Active',
            'created_by' => $this->manager->id, 'password' => bcrypt('password123'),
        ]);
        $category = Category::create(['name' => 'Snacks', 'description' => 'x']);
        $this->product = Product::create([
            'name' => 'Potato Chips 100g',
            'category_id' => $category->id,
            'quantity' => 20,
            'min_stock' => 5,
            'max_stock' => 50,
            'unit_price' => 45.00,
            'unit' => 'bag',
            'status' => 'high',
            'user_id' => $this->manager->id,
        ]);
    }

    private function checkout(array $payload)
    {
        $token = $this->cashier->createToken('test-token')->plainTextToken;
        return $this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->postJson('/api/pos/checkout', $payload);
    }

    private function seniorPayload(array $overrides = []): array
    {
        return array_merge([
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payment_method' => 'cash',
            'discount_type' => 'senior_pwd',
            'discount_rate' => 20,
            'amount_tendered' => 100,
        ], $overrides);
    }

    public function test_senior_checkout_without_customer_name_is_rejected(): void
    {
        $response = $this->checkout($this->seniorPayload(['customer_id_no' => 'SC-1234']));
        $response->assertStatus(422);
        $response->assertJsonValidationErrors('customer_name');
        $this->assertEquals(0, Sale::count());
        $this->assertEquals(20, $this->product->refresh()->quantity);
    }

    public function test_senior_checkout_without_id_number_is_rejected(): void
    {
        $response = $this->checkout($this->seniorPayload(['customer_name' => 'Lola Maria']));
        $response->assertStatus(422);
        $response->assertJsonValidationErrors('customer_id_no');
        $this->assertEquals(0, Sale::count());
    }

    public function test_senior_checkout_with_name_and_id_succeeds_and_records_both(): void
    {
        $response = $this->checkout($this->seniorPayload([
            'customer_name' => 'Lola Maria',
            'customer_id_no' => 'SC-1234',
        ]));
        $response->assertStatus(200);

        $sale = Sale::first();
        $this->assertNotNull($sale);
        $this->assertEquals('Lola Maria', $sale->customer_name);
        $this->assertEquals('SC-1234', $sale->customer_id_no);
        // 2 x ₱45 = ₱90 subtotal, 20% senior discount → ₱72.00 total.
        $this->assertEquals(72.00, (float) $sale->total_amount);
        $this->assertEquals(18, $this->product->refresh()->quantity);
    }

    public function test_non_senior_checkout_still_works_without_customer_details(): void
    {
        $response = $this->checkout([
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'discount_type' => 'percentage',
            'discount_rate' => 5,
            'amount_tendered' => 50,
        ]);
        $response->assertStatus(200);
        $this->assertEquals(1, Sale::count());
    }
}
