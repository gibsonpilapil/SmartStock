<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Member;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FullResetTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $manager;
    protected User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Admin User', 'email' => 'admin@smart.stock',
            'role' => 'Admin', 'status' => 'Active', 'password' => bcrypt('password123'),
        ]);
        $this->manager = User::factory()->create([
            'name' => 'Manager One', 'email' => 'manager@smart.stock',
            'role' => 'Manager', 'status' => 'Active', 'password' => bcrypt('password123'),
        ]);
        $this->cashier = User::factory()->create([
            'name' => 'Cashier One', 'email' => 'cashier@smart.stock',
            'role' => 'Cashier', 'status' => 'Active', 'created_by' => $this->manager->id,
        ]);
        $memberUser = User::factory()->create([
            'name' => 'Member One', 'email' => 'member@smart.stock',
            'role' => 'Member', 'status' => 'Active', 'created_by' => $this->manager->id,
        ]);

        $category = Category::create(['name' => 'General Goods']);
        $product = Product::create([
            'name' => 'Reset Test Rice 1kg', 'category_id' => $category->id,
            'quantity' => 50, 'unit_price' => 100.00, 'unit' => 'pc',
            'user_id' => $this->manager->id,
        ]);

        Transaction::create([
            'product_id' => $product->id, 'user_id' => $this->manager->id,
            'type' => 'stock_in', 'quantity' => 50, 'notes' => 'Initial stock',
        ]);

        $sale = Sale::create([
            'invoice_no' => 'INV-RESET-1', 'user_id' => $this->cashier->id,
            'subtotal' => 100, 'total_amount' => 100,
            'payment_method' => 'cash', 'status' => 'completed',
        ]);
        SaleItem::create([
            'sale_id' => $sale->id, 'product_id' => $product->id,
            'product_name' => $product->name, 'quantity' => 1,
            'unit_price' => 100, 'subtotal' => 100,
        ]);

        Member::create([
            'user_id' => $memberUser->id,
            'name' => 'Member One', 'slp_id' => 'SLP-RESET-1',
            'contact_number' => '09170000000', 'barangay' => 'Test',
            'user_type' => 'SLP Member', 'is_active' => true, 'status' => 'Active',
            'points_balance' => 10, 'credit_balance' => 0, 'total_points_earned' => 10,
            'created_by' => $this->manager->id,
        ]);

        ActivityLog::create([
            'user_id' => $this->cashier->id, 'action' => 'sale', 'model' => 'Sale',
            'model_id' => $sale->id, 'description' => 'Cashier One completed a sale',
        ]);

        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => User::class,
            'tokenable_id' => $this->cashier->id,
            'name' => 'mobile',
            'token' => hash('sha256', 'reset-test-token'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function adminSession(): array
    {
        return ['user_id' => $this->admin->id, 'user_role' => 'Admin'];
    }

    public function test_admin_full_reset_wipes_everything_except_admin_and_keeps_backups(): void
    {
        $response = $this->withSession($this->adminSession())
            ->post('/settings/full-reset', ['confirm' => 'RESET']);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // Only the Admin account remains
        $this->assertSame(1, User::count());
        $this->assertSame('Admin', User::first()->role);

        // All business data is gone
        $this->assertSame(0, Product::count());
        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, Sale::count());
        $this->assertSame(0, SaleItem::count());
        $this->assertSame(0, Member::count());
        $this->assertSame(0, DB::table('personal_access_tokens')->count());

        // The reset itself is the first entry of the fresh audit log
        $this->assertSame(1, ActivityLog::count());
        $this->assertSame('system_reset', ActivityLog::first()->action);

        // Backups were taken inside the database before wiping
        $tables = collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'table'"))->pluck('name');
        $this->assertTrue($tables->contains(fn ($t) => str_starts_with($t, 'products_backup_')));
        $this->assertTrue($tables->contains(fn ($t) => str_starts_with($t, 'users_backup_')));
        $productsBackup = $tables->first(fn ($t) => str_starts_with($t, 'products_backup_'));
        $this->assertSame(1, DB::table($productsBackup)->count());
    }

    public function test_manager_cannot_perform_full_reset(): void
    {
        $response = $this->withSession([
            'user_id' => $this->manager->id, 'user_role' => 'Manager',
        ])->post('/settings/full-reset', ['confirm' => 'RESET']);

        $response->assertRedirect(route('settings.index'));
        $response->assertSessionHasErrors('error');

        $this->assertSame(4, User::count());
        $this->assertSame(1, Product::count());
        $this->assertSame(1, Sale::count());
    }

    public function test_full_reset_requires_typing_reset(): void
    {
        $response = $this->withSession($this->adminSession())
            ->post('/settings/full-reset', ['confirm' => 'yes delete everything']);

        $response->assertSessionHasErrors('error');

        $this->assertSame(4, User::count());
        $this->assertSame(1, Product::count());
        $this->assertSame(1, Member::count());
    }
}
