<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsExportCashierAuditTest extends TestCase
{
    use RefreshDatabase;

    protected User $managerA;
    protected User $managerB;
    protected User $cashierA1;
    protected User $cashierA2;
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
        $cashierB = User::factory()->create([
            'name' => 'Cashier Beta', 'email' => 'cashier.b@smart.stock',
            'role' => 'Cashier', 'status' => 'Active', 'created_by' => $this->managerB->id,
        ]);

        $category = Category::create(['name' => 'General Goods']);
        $product = Product::create([
            'name' => 'Export Audit Rice 1kg', 'category_id' => $category->id,
            'quantity' => 100, 'unit_price' => 100.00, 'unit' => 'pc',
            'user_id' => $this->managerA->id,
        ]);

        $this->makeSale($product, $this->cashierA1, 300.00, 'completed', 3);
        $this->makeSale($product, $this->cashierA2, 200.00, 'completed', 2);
        $this->makeSale($product, $this->cashierA1, 100.00, 'voided', 1);
        // Another store's cashier — must never appear in Store Alpha's export.
        $this->makeSale($product, $cashierB, 999.00, 'completed', 9);
    }

    private function makeSale(Product $product, User $cashier, float $total, string $status, int $qty): Sale
    {
        $this->invoiceSeq++;
        $sale = Sale::create([
            'invoice_no' => 'INV-EXP-' . $this->invoiceSeq,
            'user_id' => $cashier->id,
            'customer_name' => 'Walk-in',
            'subtotal' => $total,
            'total_amount' => $total,
            'payment_method' => 'cash',
            'status' => $status,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => $qty,
            'unit_price' => 100.00,
            'subtotal' => $qty * 100.00,
        ]);

        return $sale;
    }

    private function asManagerA()
    {
        return $this->withSession([
            'user_id' => $this->managerA->id, 'user_role' => 'Manager',
        ]);
    }

    public function test_csv_export_contains_per_cashier_audit_for_own_store_only(): void
    {
        $response = $this->asManagerA()->get('/reports/export?format=csv&period=today');
        $response->assertStatus(200);

        $content = $response->streamedContent();
        $this->assertStringContainsString('PER-CASHIER AUDIT', $content);
        $this->assertStringContainsString('All Cashiers', $content);
        $this->assertStringContainsString('Cashier Alpha One', $content);
        $this->assertStringContainsString('Cashier Alpha Two', $content);
        $this->assertStringNotContainsString('Cashier Beta', $content);
    }

    public function test_csv_export_labels_and_scopes_to_the_selected_cashier(): void
    {
        $response = $this->asManagerA()->get('/reports/export?format=csv&period=today&cashier_id=' . $this->cashierA1->id);
        $response->assertStatus(200);

        $content = $response->streamedContent();
        $this->assertStringContainsString('PER-CASHIER AUDIT', $content);
        $this->assertStringContainsString('Cashier Alpha One', $content);
        $this->assertStringNotContainsString('Cashier Alpha Two', $content);
        $this->assertStringNotContainsString('All Cashiers', $content);
    }

    public function test_excel_export_contains_per_cashier_audit_and_cashier_label(): void
    {
        $response = $this->asManagerA()->get('/reports/export?period=today&cashier_id=' . $this->cashierA2->id);
        $response->assertStatus(200);

        $content = $response->streamedContent();
        $this->assertStringContainsString('PER-CASHIER AUDIT', $content);
        $this->assertStringContainsString('Cashier Alpha Two', $content);
        $this->assertStringNotContainsString('Cashier Alpha One', $content);
        $this->assertStringNotContainsString('Cashier Beta', $content);
    }
}
