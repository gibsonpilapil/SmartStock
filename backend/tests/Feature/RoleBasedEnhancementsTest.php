<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\ActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;

class RoleBasedEnhancementsTest extends TestCase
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
            'role' => 'Admin',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->manager = User::factory()->create([
            'role' => 'Manager',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->cashier = User::factory()->create([
            'role' => 'Cashier',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->category = Category::create([
            'name' => 'Beverages',
            'description' => 'Cold & Hot drinks',
        ]);

        $this->product = Product::create([
            'name' => 'Bottled Water 500ml',
            'category_id' => $this->category->id,
            'quantity' => 5,
            'min_stock' => 10,
            'max_stock' => 50,
            'unit_price' => 15.00,
            'unit' => 'bottle',
            'barcode' => '480001234567',
            'status' => 'low',
            'user_id' => $this->manager->id,
        ]);
    }

    public function test_manager_can_export_restock_list_as_csv(): void
    {
        $response = $this->withSession([
            'user_id' => $this->manager->id,
            'user_role' => 'Manager',
        ])->get('/products/restock-export');

        $response->assertStatus(200);
        $response->assertHeader('content-type', 'text/csv; charset=utf-8');

        $content = $response->streamedContent();
        $this->assertStringContainsString('ID,Barcode,"Product Name",Category,"Current Stock",Unit,Status,"Min Stock","Max Stock","Suggested Restock Qty","Unit Price (₱)","Estimated Cost (₱)","Expiry Date"', $content);
        $this->assertStringContainsString('Bottled Water 500ml', $content);
        $this->assertStringContainsString('480001234567', $content);
        $this->assertStringContainsString('TOTAL', $content);
    }

    public function test_manager_can_log_waste_stock_out(): void
    {
        $response = $this->withSession([
            'user_id' => $this->manager->id,
            'user_role' => 'Manager',
        ])->post("/products/{$this->product->id}/waste", [
            'quantity' => 2,
            'reason' => 'Damaged bottle leak',
        ]);

        $response->assertRedirect();
        
        $this->product->refresh();
        $this->assertEquals(3, $this->product->quantity);

        // Check Activity Log created
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'waste',
            'model' => 'Product',
            'model_id' => $this->product->id,
        ]);
    }

    public function test_api_restock_list_returns_low_stock_items(): void
    {
        $token = $this->manager->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/products/restock-list');

        $response->assertStatus(200);
        $response->assertJsonFragment([
            'name' => 'Bottled Water 500ml',
            'suggested_restock' => 45, // 50 max_stock - 5 current
        ]);
    }

    public function test_api_inventory_shelf_audit_adjusts_stock_and_logs_discrepancy(): void
    {
        $token = $this->manager->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson("/api/products/{$this->product->id}/audit", [
            'physical_count' => 8,
            'notes' => 'Month-end physical count verification',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.discrepancy', 3);
        $response->assertJsonPath('data.system_count', 5);
        $response->assertJsonPath('data.physical_count', 8);

        $this->product->refresh();
        $this->assertEquals(8, $this->product->quantity);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'audit',
            'model' => 'Product',
            'model_id' => $this->product->id,
        ]);
    }
}
