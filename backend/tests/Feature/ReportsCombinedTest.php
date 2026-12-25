<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportsCombinedTest extends TestCase
{
    use RefreshDatabase;

    protected User $managerA;
    protected User $managerB;
    protected User $cashierA1;
    protected User $cashierA2;
    protected User $cashierB;
    protected Product $product;
    protected Sale $saleA1;
    protected Sale $saleA2;
    protected Sale $saleB;
    protected int $invoiceSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->managerA = User::factory()->create([
            'name' => 'Manager Store Alpha', 'email' => 'manager.a@smart.stock',
            'role' => 'Manager', 'status' => 'Active', 'password' => bcrypt('password123'),
        ]);
        $this->managerB = User::factory()->create([
            'name' => 'Manager Store Beta', 'email' => 'manager.b@smart.stock',
            'role' => 'Manager', 'status' => 'Active', 'password' => bcrypt('password123'),
        ]);
        $this->cashierA1 = User::factory()->create([
            'name' => 'Cashier Alpha One', 'email' => 'cashier.a1@smart.stock',
            'role' => 'Cashier', 'status' => 'Active', 'created_by' => $this->managerA->id,
        ]);
        $this->cashierA2 = User::factory()->create([
            'name' => 'Cashier Alpha Two', 'email' => 'cashier.a2@smart.stock',
            'role' => 'Cashier', 'status' => 'Active', 'created_by' => $this->managerA->id,
        ]);
        $this->cashierB = User::factory()->create([
            'name' => 'Cashier Beta', 'email' => 'cashier.b@smart.stock',
            'role' => 'Cashier', 'status' => 'Active', 'created_by' => $this->managerB->id,
        ]);

        $category = Category::create(['name' => 'General Goods']);
        $this->product = Product::create([
            'name' => 'Combined Report Rice 1kg', 'category_id' => $category->id,
            'quantity' => 100, 'unit_price' => 100.00, 'unit' => 'pc',
            'user_id' => $this->managerA->id,
        ]);

        // Store Alpha sales (today)
        $this->saleA1 = $this->makeSale($this->cashierA1, 300.00, 'completed', 3);
        $this->saleA2 = $this->makeSale($this->cashierA2, 200.00, 'completed', 2);
        $this->makeSale($this->cashierA1, 100.00, 'voided', 1);
        // Store Beta sale — must never appear in Store Alpha's reports
        $this->saleB = $this->makeSale($this->cashierB, 999.00, 'completed', 9);

        // A waste stock_out movement: the old Transaction-based report
        // counted this as a "sale". The Sale-based report must not.
        Transaction::create([
            'product_id' => $this->product->id,
            'user_id' => $this->cashierA1->id,
            'type' => 'stock_out',
            'quantity' => 5,
            'notes' => '[Waste / Discard] Damaged packaging',
        ]);

        ActivityLog::create([
            'user_id' => $this->cashierA1->id, 'action' => 'sale', 'model' => 'Sale',
            'model_id' => $this->saleA1->id, 'description' => 'Cashier Alpha One completed a sale',
        ]);
        ActivityLog::create([
            'user_id' => $this->cashierA2->id, 'action' => 'sale', 'model' => 'Sale',
            'model_id' => $this->saleA2->id, 'description' => 'Cashier Alpha Two completed a sale',
        ]);
    }

    private function makeSale(User $cashier, float $total, string $status, int $qty): Sale
    {
        $this->invoiceSeq++;
        $sale = Sale::create([
            'invoice_no' => 'INV-TEST-' . $this->invoiceSeq,
            'user_id' => $cashier->id,
            'customer_name' => 'Walk-in',
            'subtotal' => $total,
            'total_amount' => $total,
            'payment_method' => 'cash',
            'status' => $status,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'quantity' => $qty,
            'unit_price' => 100.00,
            'subtotal' => $qty * 100.00,
        ]);

        return $sale;
    }

    private function reportProps($response): array
    {
        return $response->viewData('page')['props'];
    }

    public function test_combined_reports_use_sale_totals_and_exclude_waste_and_other_stores(): void
    {
        $response = $this->withSession([
            'user_id' => $this->managerA->id, 'user_role' => 'Manager',
        ])->get('/reports?period=today');
        $response->assertStatus(200);

        $props = $this->reportProps($response);

        // 300 + 200 completed in Store Alpha. Not the voided 100, not
        // Store Beta's 999, and the waste stock_out adds nothing.
        $this->assertSame(500.00, (float) $props['totalRevenue']);

        $detailed = collect($props['detailedSales']);
        $this->assertCount(1, $detailed);
        $this->assertSame(5, (int) $detailed->first()['total_sold']);
        $this->assertSame(500.00, (float) $detailed->first()['revenue']);
        $this->assertSame(2, (int) $detailed->first()['transaction_count']);

        // The Sales History section is part of the same page now.
        $invoiceNos = collect($props['sales']['data'])->pluck('invoice_no')->all();
        $this->assertContains($this->saleA1->invoice_no, $invoiceNos);
        $this->assertContains($this->saleA2->invoice_no, $invoiceNos);
        $this->assertNotContains($this->saleB->invoice_no, $invoiceNos);
    }

    public function test_per_cashier_audit_separates_each_cashier(): void
    {
        $response = $this->withSession([
            'user_id' => $this->managerA->id, 'user_role' => 'Manager',
        ])->get('/reports?period=today');
        $response->assertStatus(200);

        $perCashier = collect($this->reportProps($response)['perCashier'])->keyBy('user_id');

        $this->assertTrue($perCashier->has($this->cashierA1->id));
        $this->assertSame(1, $perCashier[$this->cashierA1->id]['completed_count']);
        $this->assertSame(300.00, $perCashier[$this->cashierA1->id]['total_revenue']);
        $this->assertSame(1, $perCashier[$this->cashierA1->id]['voided_count']);

        $this->assertTrue($perCashier->has($this->cashierA2->id));
        $this->assertSame(200.00, $perCashier[$this->cashierA2->id]['total_revenue']);

        // The other store's cashier is not part of this store's audit.
        $this->assertFalse($perCashier->has($this->cashierB->id));
    }

    public function test_cashier_filter_scopes_figures_sales_and_activity_to_one_cashier(): void
    {
        $response = $this->withSession([
            'user_id' => $this->managerA->id, 'user_role' => 'Manager',
        ])->get('/reports?period=today&cashier_id=' . $this->cashierA1->id);
        $response->assertStatus(200);

        $props = $this->reportProps($response);
        $this->assertSame(300.00, (float) $props['totalRevenue']);
        $this->assertSame($this->cashierA1->id, (int) $props['selectedCashierId']);

        $saleCashierIds = collect($props['sales']['data'])->pluck('user_id')->unique()->all();
        $this->assertSame([$this->cashierA1->id], $saleCashierIds);

        $descriptions = collect($props['cashierActivity'])->pluck('description')->all();
        $this->assertContains('Cashier Alpha One completed a sale', $descriptions);
        $this->assertNotContains('Cashier Alpha Two completed a sale', $descriptions);
    }

    public function test_cashier_viewing_reports_is_locked_to_their_own_audit(): void
    {
        // Even if a cashier passes another cashier's id, they stay on their own.
        $response = $this->withSession([
            'user_id' => $this->cashierA1->id, 'user_role' => 'Cashier',
        ])->get('/reports?period=today&cashier_id=' . $this->cashierA2->id);
        $response->assertStatus(200);

        $props = $this->reportProps($response);
        $this->assertSame($this->cashierA1->id, (int) $props['selectedCashierId']);
        $this->assertSame(300.00, (float) $props['totalRevenue']);

        $perCashierIds = collect($props['perCashier'])->pluck('user_id')->all();
        $this->assertSame([$this->cashierA1->id], $perCashierIds);
    }

    public function test_sales_index_redirects_to_combined_reports(): void
    {
        $response = $this->withSession([
            'user_id' => $this->managerA->id, 'user_role' => 'Manager',
        ])->get('/sales');

        $response->assertStatus(302);
        $this->assertStringContainsString('/reports', $response->headers->get('Location'));
    }

    public function test_api_reports_are_sale_based_with_per_cashier_summary(): void
    {
        Sanctum::actingAs($this->managerA);

        $response = $this->getJson('/api/reports?period=daily');
        $response->assertStatus(200);
        $this->assertSame(500.00, (float) $response->json('data.totalRevenue'));

        $perCashier = collect($response->json('data.perCashier'))->keyBy('user_id');
        $this->assertSame(300.00, $perCashier[$this->cashierA1->id]['total_revenue']);
        $this->assertSame(200.00, $perCashier[$this->cashierA2->id]['total_revenue']);
        $this->assertFalse($perCashier->has($this->cashierB->id));

        $detailed = collect($response->json('data.detailedSales'));
        $this->assertSame(5, (int) $detailed->first()['total_sold']);
        $this->assertSame(500.00, (float) $detailed->first()['revenue']);

        // cashier_id scopes the headline figures to the audited cashier
        $filtered = $this->getJson('/api/reports?period=daily&cashier_id=' . $this->cashierA2->id);
        $filtered->assertStatus(200);
        $this->assertSame(200.00, (float) $filtered->json('data.totalRevenue'));
    }

    public function test_api_pos_sales_cashier_audit_filter_and_self_scope(): void
    {
        // Manager auditing one cashier of their store
        Sanctum::actingAs($this->managerA);
        $audited = $this->getJson('/api/pos/sales?cashier_id=' . $this->cashierA2->id);
        $audited->assertStatus(200);
        $ids = collect($audited->json('data'))->pluck('user_id')->unique()->all();
        $this->assertSame([$this->cashierA2->id], $ids);

        // Manager cannot audit the other store's cashier through the filter
        $cross = $this->getJson('/api/pos/sales?cashier_id=' . $this->cashierB->id);
        $cross->assertStatus(200);
        $this->assertCount(0, $cross->json('data'));

        // A cashier asking for someone else's sales still only gets their own
        Sanctum::actingAs($this->cashierA1);
        $own = $this->getJson('/api/pos/sales?cashier_id=' . $this->cashierA2->id);
        $own->assertStatus(200);
        $ownIds = collect($own->json('data'))->pluck('user_id')->unique()->all();
        $this->assertSame([$this->cashierA1->id], $ownIds);
    }
}
