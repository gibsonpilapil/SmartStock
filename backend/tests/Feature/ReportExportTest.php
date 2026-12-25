<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Member;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;
    protected Product $product;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->create([
            'role' => 'Manager',
            'status' => 'Active',
            'name' => 'Manager Maria',
        ]);

        $this->category = Category::create(['name' => 'Beverages']);

        $this->product = Product::create([
            'barcode' => 'BEV001',
            'name' => 'Orange Juice 1L',
            'category_id' => $this->category->id,
            'unit_price' => 75.00,
            'quantity' => 120,
            'unit' => 'bottle',
            'status' => 'good',
        ]);

        // Create stock_out transactions
        Transaction::create([
            'product_id' => $this->product->id,
            'user_id' => $this->manager->id,
            'type' => 'stock_out',
            'quantity' => 10,
            'notes' => 'Sale transaction POS-20260915-0001',
            'created_at' => Carbon::now(),
        ]);
    }

    public function test_monthly_report_exports_complete_styled_excel_xml(): void
    {
        $response = $this->withSession([
            'user_id' => $this->manager->id,
            'user_role' => $this->manager->role,
            'user_name' => $this->manager->name,
        ])->get('/reports/export?period=monthly');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8');

        $content = $response->streamedContent();

        // 1. Excel XML Structure
        $this->assertStringContainsString('<?xml version="1.0" encoding="UTF-8"?>', $content);
        $this->assertStringContainsString('urn:schemas-microsoft-com:office:spreadsheet', $content);
        $this->assertStringContainsString('SMARTSTOCK INVENTORY &amp; SALES MANAGEMENT SYSTEM', $content);

        // 2. Executive Audit & Summary Totals
        $this->assertStringContainsString('SUMMARY REPORT AUDIT &amp; TOTALS', $content);
        $this->assertStringContainsString('GRAND TOTAL SALES REVENUE', $content);
        $this->assertStringContainsString('Total Units / Items Sold', $content);
        $this->assertStringContainsString('Total Sales Transactions Recorded', $content);

        // 3. Product & Category Data
        $this->assertStringContainsString('Orange Juice 1L', $content);
        $this->assertStringContainsString('BEV001', $content);
        $this->assertStringContainsString('Beverages', $content);
        $this->assertStringContainsString('GRAND TOTAL REVENUE', $content);
        $this->assertStringContainsString('750', $content); // 10 * 75
    }

    public function test_monthly_report_exports_complete_csv(): void
    {
        $response = $this->withSession([
            'user_id' => $this->manager->id,
            'user_role' => $this->manager->role,
            'user_name' => $this->manager->name,
        ])->get('/reports/export?period=monthly&format=csv');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();

        $this->assertStringContainsString('EXECUTIVE SUMMARY', $content);
        $this->assertStringContainsString('PRODUCT SALES BREAKDOWN', $content);
        $this->assertStringContainsString('Orange Juice 1L', $content);
        $this->assertStringContainsString('BEV001', $content);
        $this->assertStringContainsString('Beverages', $content);
        $this->assertStringContainsString('GRAND TOTAL', $content);
    }
}
