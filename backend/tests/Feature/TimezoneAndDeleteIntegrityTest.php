<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Member;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/**
 * PR E — timezone & delete integrity.
 *
 * - The app ran on UTC while every store is in the Philippines: "today"
 *   (POS shift totals, invoice day, report ranges) was wrong from
 *   00:00–08:00 Manila. Timezone is now Asia/Manila, and the API report
 *   windows are calendar periods like the web's (they were rolling).
 * - Users and members are soft-deletable: deleting an account no longer
 *   cascade-wipes the store's sales/ledger/audit history with it. The
 *   full system reset still hard-wipes (forceDelete, incl. trashed rows).
 * - Member barcodes are unique per store, not globally.
 */
class TimezoneAndDeleteIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $managerA;
    protected $managerB;
    protected $cashierA;

    protected function setUp(): void
    {
        parent::setUp();

        $mk = fn (array $attrs) => User::factory()->create(array_merge([
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ], $attrs));

        $this->admin = $mk(['role' => 'Admin', 'email' => 'admin@smart.stock']);
        $this->managerA = $mk(['role' => 'Manager']);
        $this->managerB = $mk(['role' => 'Manager']);
        $this->cashierA = $mk(['role' => 'Cashier', 'created_by' => $this->managerA->id]);
    }

    private function webAs(User $user)
    {
        return $this->withSession([
            'user_id' => $user->id,
            'user_role' => $user->role,
            'user_name' => $user->name,
        ]);
    }

    private function apiAs(User $user)
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $user->createToken('test-token')->plainTextToken]);
    }

    private function makeSale(User $cashier, float $amount, $createdAt): Sale
    {
        $sale = Sale::create([
            'invoice_no' => 'POS-E-' . uniqid(),
            'user_id' => $cashier->id,
            'subtotal' => $amount,
            'total_amount' => $amount,
            'payment_method' => 'cash',
            'amount_tendered' => $amount,
            'change_amount' => 0,
            'status' => 'completed',
        ]);
        // created_at is not mass-assignable; pin the timestamp explicitly.
        $sale->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();
        return $sale;
    }

    // ---------- Timezone & report windows ----------

    public function test_app_timezone_is_asia_manila(): void
    {
        $this->assertEquals('Asia/Manila', config('app.timezone'));
        $this->assertEquals('Asia/Manila', now()->tzName);
    }

    public function test_api_weekly_report_uses_the_calendar_week(): void
    {
        $this->makeSale($this->cashierA, 100.00, now()->startOfWeek()->addHour());
        // One second before this week began: inside the old rolling
        // subWeek() window, outside the calendar week.
        $this->makeSale($this->cashierA, 500.00, now()->startOfWeek()->subSecond());

        $response = $this->apiAs($this->managerA)->getJson('/api/reports?period=weekly');
        $response->assertStatus(200);
        $this->assertEquals(100.0, (float) $response->json('data.totalRevenue'));
    }

    // ---------- Soft deletes ----------

    public function test_deleting_a_user_is_soft_and_preserves_sales_history(): void
    {
        $sale = $this->makeSale($this->cashierA, 250.00, now());

        $response = $this->webAs($this->admin)->delete("/users/{$this->cashierA->id}");
        $response->assertRedirect();

        $this->assertSoftDeleted('users', ['id' => $this->cashierA->id]);
        $this->assertNull(User::find($this->cashierA->id), 'Deleted user must disappear from normal lookups (incl. login)');
        $this->assertEquals(1, Sale::count(), 'Sales history must survive the account deletion');
        $this->assertEquals($this->cashierA->id, $sale->refresh()->user_id);
    }

    public function test_deleting_a_member_is_soft_and_preserves_points_history(): void
    {
        $member = Member::create([
            'name' => 'History Member',
            'status' => 'Active',
            'created_by' => $this->managerA->id,
            'points_balance' => 10,
            'credit_balance' => 0,
            'total_points_earned' => 10,
        ]);
        DB::table('member_point_transactions')->insert([
            'member_id' => $member->id,
            'type' => 'earn',
            'points' => 10,
            'value' => 0,
            'reference' => 'POS-E-1',
            'notes' => 'seed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->webAs($this->managerA)->delete("/members/{$member->id}");
        $response->assertRedirect();

        $this->assertSoftDeleted('members', ['id' => $member->id]);
        $this->assertNull(Member::find($member->id));
        $this->assertEquals(1, DB::table('member_point_transactions')->count(), 'Points history must survive the member deletion');
    }

    public function test_full_reset_hard_wipes_even_soft_deleted_users(): void
    {
        $this->cashierA->delete(); // soft-deleted before the reset
        $this->assertSoftDeleted('users', ['id' => $this->cashierA->id]);

        $response = $this->webAs($this->admin)->post('/settings/full-reset', ['confirm' => 'RESET']);
        $response->assertSessionHas('success');

        $this->assertEquals(1, User::withTrashed()->count(), 'Reset must force-delete trashed rows too, or their e-mails stay reserved');
        $this->assertNull(User::withTrashed()->find($this->cashierA->id));
    }

    public function test_boot_seeder_restores_a_soft_deleted_admin_instead_of_crashing(): void
    {
        $this->admin->delete();
        $this->assertSoftDeleted('users', ['id' => $this->admin->id]);

        (new \Database\Seeders\UserSeeder())->run();

        $admin = User::where('email', 'admin@smart.stock')->first();
        $this->assertNotNull($admin, 'Seeder must restore the soft-deleted admin (it runs on every boot)');
        $this->assertNull($admin->deleted_at);
    }

    // ---------- Member barcode per store ----------

    public function test_member_barcode_is_unique_per_store_not_globally(): void
    {
        $payload = fn (string $email) => [
            'name' => 'Barcode Member ' . $email,
            'email' => $email,
            'password' => 'password123',
            'barcode' => 'BC-100',
        ];

        $first = $this->webAs($this->managerA)->post('/members', $payload('one@x.test'));
        $first->assertSessionHasNoErrors();
        $this->assertDatabaseHas('members', ['barcode' => 'BC-100', 'created_by' => $this->managerA->id]);

        // A different store may register the same card number.
        $second = $this->webAs($this->managerB)->post('/members', $payload('two@x.test'));
        $second->assertSessionHasNoErrors();
        $this->assertDatabaseHas('members', ['barcode' => 'BC-100', 'created_by' => $this->managerB->id]);

        // But not twice within the same store.
        $third = $this->webAs($this->managerA)->post('/members', $payload('three@x.test'));
        $third->assertSessionHasErrors('barcode');
        $this->assertEquals(2, Member::where('barcode', 'BC-100')->count());
    }

    // ---------- Category delete guard (regression) ----------

    public function test_category_with_products_cannot_be_deleted(): void
    {
        $category = Category::create(['name' => 'Guarded', 'description' => 'x']);
        Product::create([
            'name' => 'Guarded Product',
            'category_id' => $category->id,
            'quantity' => 5,
            'min_stock' => 1,
            'max_stock' => 10,
            'unit_price' => 10.00,
            'unit' => 'pc',
            'status' => 'medium',
            'user_id' => $this->managerA->id,
        ]);

        $denied = $this->apiAs($this->managerA)->deleteJson("/api/categories/{$category->id}");
        $denied->assertStatus(400);
        $this->assertDatabaseHas('categories', ['id' => $category->id]);
        $this->assertEquals(1, Product::count(), 'Category deletion must never cascade into products');

        $empty = Category::create(['name' => 'Empty', 'description' => 'x']);
        $allowed = $this->apiAs($this->managerA)->deleteJson("/api/categories/{$empty->id}");
        $allowed->assertStatus(200);
    }
}
