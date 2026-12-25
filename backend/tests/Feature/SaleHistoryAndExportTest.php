<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SaleHistoryAndExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $manager;
    protected User $cashier;
    protected Member $member;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'Admin',
            'status' => 'Active',
        ]);

        $this->manager = User::factory()->create([
            'role' => 'Manager',
            'status' => 'Active',
        ]);

        $this->cashier = User::factory()->create([
            'role' => 'Cashier',
            'status' => 'Active',
        ]);

        $this->member = Member::create([
            'name' => 'Juan Dela Cruz',
            'slp_id' => 'SLP-2026-0099',
            'barcode' => 'SLP99001',
            'phone' => '09123456789',
            'status' => 'active',
            'points_balance' => 150,
            'join_date' => Carbon::now()->subMonths(3),
        ]);

        $category = \App\Models\Category::create([
            'name' => 'Grains',
        ]);

        $this->product = Product::create([
            'barcode' => 'ITEM001',
            'name' => 'Highland Rice 25kg',
            'category_id' => $category->id,
            'unit' => 'sack',
            'unit_price' => 1250.00,
            'quantity' => 50,
            'status' => 'good',
        ]);
    }

    public function test_manager_and_admin_can_access_sales_history_with_filters(): void
    {
        // 1. Create a member sale today
        $memberSale = Sale::create([
            'user_id' => $this->cashier->id,
            'member_id' => $this->member->id,
            'invoice_no' => 'INV-2026-0001',
            'customer_name' => 'Juan Dela Cruz',
            'subtotal' => 1250.00,
            'discount_amount' => 50.00,
            'discount_type' => 'points',
            'total_amount' => 1200.00,
            'amount_tendered' => 1200.00,
            'change_amount' => 0.00,
            'payment_method' => 'cash',
            'payment_reference' => null,
            'status' => 'completed',
            'notes' => 'Member transaction',
            'created_at' => Carbon::today()->addHours(9),
        ]);

        SaleItem::create([
            'sale_id' => $memberSale->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'quantity' => 1,
            'unit_price' => 1250.00,
            'subtotal' => 1250.00,
        ]);

        // 2. Create a visitor sale today
        $visitorSale = Sale::create([
            'user_id' => $this->cashier->id,
            'member_id' => null,
            'invoice_no' => 'INV-2026-0002',
            'customer_name' => 'Walk-in Visitor',
            'subtotal' => 550.00,
            'discount_amount' => 0.00,
            'discount_type' => 'none',
            'total_amount' => 550.00,
            'amount_tendered' => 600.00,
            'change_amount' => 50.00,
            'payment_method' => 'gcash',
            'payment_reference' => 'GCASH987654',
            'status' => 'completed',
            'notes' => 'Visitor transaction',
            'created_at' => Carbon::today()->addHours(10),
        ]);

        // 3. Test Admin accessing /sales with period=today
        $response = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => $this->admin->role,
        ])->get('/sales?period=today');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Sales/Index')
            ->has('sales.data', 2)
            ->where('filters.period', 'today')
            ->where('metrics.totalCompleted', 2)
            ->where('metrics.memberCount', 1)
            ->where('metrics.visitorCount', 1)
            ->where('metrics.totalRevenue', fn ($val) => (float) $val === 1750.0)
            ->where('metrics.memberRevenue', fn ($val) => (float) $val === 1200.0)
            ->where('metrics.visitorRevenue', fn ($val) => (float) $val === 550.0)
        );

        // 4. Test filtering by customer_type=member
        $memberFilterResponse = $this->withSession([
            'user_id' => $this->manager->id,
            'user_role' => $this->manager->role,
        ])->get('/sales?customer_type=member');

        $memberFilterResponse->assertStatus(200);
        $memberFilterResponse->assertInertia(fn (Assert $page) => $page
            ->component('Sales/Index')
            ->has('sales.data', 1)
            ->where('sales.data.0.invoice_no', 'INV-2026-0001')
            ->where('metrics.totalRevenue', fn ($val) => (float) $val === 1200.0)
        );

        // 5. Test filtering by customer_type=visitor
        $visitorFilterResponse = $this->withSession([
            'user_id' => $this->manager->id,
            'user_role' => $this->manager->role,
        ])->get('/sales?customer_type=visitor');

        $visitorFilterResponse->assertStatus(200);
        $visitorFilterResponse->assertInertia(fn (Assert $page) => $page
            ->component('Sales/Index')
            ->has('sales.data', 1)
            ->where('sales.data.0.invoice_no', 'INV-2026-0002')
            ->where('metrics.totalRevenue', fn ($val) => (float) $val === 550.0)
        );
    }

    public function test_sales_export_excel_and_csv_contain_customer_type_and_total_calculations(): void
    {
        // 1. Create a member sale
        $sale1 = Sale::create([
            'user_id' => $this->cashier->id,
            'member_id' => $this->member->id,
            'invoice_no' => 'INV-EX-001',
            'customer_name' => 'Juan Dela Cruz',
            'subtotal' => 2500.00,
            'discount_amount' => 100.00,
            'discount_type' => 'points',
            'total_amount' => 2400.00,
            'amount_tendered' => 2500.00,
            'change_amount' => 100.00,
            'payment_method' => 'cash',
            'status' => 'completed',
            'created_at' => Carbon::now(),
        ]);

        SaleItem::create([
            'sale_id' => $sale1->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'quantity' => 2,
            'unit_price' => 1250.00,
            'subtotal' => 2500.00,
        ]);

        // 2. Create a visitor sale
        Sale::create([
            'user_id' => $this->cashier->id,
            'member_id' => null,
            'invoice_no' => 'INV-EX-002',
            'customer_name' => 'Maria Visitor',
            'subtotal' => 600.00,
            'discount_amount' => 0.00,
            'discount_type' => 'none',
            'total_amount' => 600.00,
            'amount_tendered' => 600.00,
            'change_amount' => 0.00,
            'payment_method' => 'maya',
            'payment_reference' => 'MAYA12345',
            'status' => 'completed',
            'created_at' => Carbon::now(),
        ]);

        // Test Default Formatted Excel Export (.xls SpreadsheetML)
        $excelResponse = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => $this->admin->role,
        ])->get('/sales/export?period=this_month');

        $excelResponse->assertStatus(200);
        $excelResponse->assertHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8');
        
        $excelContent = $excelResponse->streamedContent();

        // Verify XML Excel Structure & Data
        $this->assertStringContainsString('<?xml version="1.0" encoding="UTF-8"?>', $excelContent);
        $this->assertStringContainsString('urn:schemas-microsoft-com:office:spreadsheet', $excelContent);
        $this->assertStringContainsString('INV-EX-001', $excelContent);
        $this->assertStringContainsString('SLP Member', $excelContent);
        $this->assertStringContainsString('SLP-2026-0099', $excelContent);
        $this->assertStringContainsString('INV-EX-002', $excelContent);
        $this->assertStringContainsString('Visitor', $excelContent);
        $this->assertStringContainsString('MAYA', $excelContent);
        $this->assertStringContainsString('GRAND TOTAL SALES REVENUE', $excelContent);
        $this->assertStringContainsString('3000', $excelContent); // 2400 + 600

        // Test CSV Export Fallback
        $csvResponse = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => $this->admin->role,
        ])->get('/sales/export?period=this_month&format=csv');

        $csvResponse->assertStatus(200);
        $csvResponse->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('INV-EX-001', $csvContent);
        $this->assertStringContainsString('SLP Member', $csvContent);
        $this->assertStringContainsString('GRAND TOTAL SALES REVENUE', $csvContent);
    }
}
