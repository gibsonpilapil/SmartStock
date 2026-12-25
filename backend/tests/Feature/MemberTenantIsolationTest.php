<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Member;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MemberTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $managerA;
    protected User $managerB;
    protected User $cashierA;
    protected User $cashierB;
    protected Member $memberA;
    protected Member $memberB;
    protected Product $productA;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->admin = User::factory()->create([
            'name' => 'Admin Boss',
            'email' => 'admin@smart.stock',
            'role' => 'Admin',
            'status' => 'Active',
        ]);

        $this->managerA = User::factory()->create([
            'name' => 'Manager Store Alpha',
            'email' => 'manager.a@smart.stock',
            'role' => 'Manager',
            'status' => 'Active',
            'created_by' => $this->admin->id,
        ]);

        $this->managerB = User::factory()->create([
            'name' => 'Manager Store Beta',
            'email' => 'manager.b@smart.stock',
            'role' => 'Manager',
            'status' => 'Active',
            'created_by' => $this->admin->id,
        ]);

        $this->cashierA = User::factory()->create([
            'name' => 'Cashier Alpha',
            'email' => 'cashier.a@smart.stock',
            'role' => 'Cashier',
            'status' => 'Active',
            'created_by' => $this->managerA->id,
        ]);

        $this->cashierB = User::factory()->create([
            'name' => 'Cashier Beta',
            'email' => 'cashier.b@smart.stock',
            'role' => 'Cashier',
            'status' => 'Active',
            'created_by' => $this->managerB->id,
        ]);

        $memberUserA = User::factory()->create([
            'name' => 'Member Alpha',
            'email' => 'member.a@smart.stock',
            'role' => 'Member',
            'status' => 'Active',
            'created_by' => $this->managerA->id,
        ]);

        $memberUserB = User::factory()->create([
            'name' => 'Member Beta',
            'email' => 'member.b@smart.stock',
            'role' => 'Member',
            'status' => 'Active',
            'created_by' => $this->managerB->id,
        ]);

        $this->memberA = Member::create([
            'user_id' => $memberUserA->id,
            'created_by' => $this->managerA->id,
            'name' => 'Member Alpha',
            'slp_id' => 'SLP-ALPHA',
            'barcode' => 'BAR-ALPHA',
            'status' => 'Active',
            'points_balance' => 100,
            'credit_balance' => 50.00,
            'total_points_earned' => 500,
        ]);

        $this->memberB = Member::create([
            'user_id' => $memberUserB->id,
            'created_by' => $this->managerB->id,
            'name' => 'Member Beta',
            'slp_id' => 'SLP-BETA',
            'barcode' => 'BAR-BETA',
            'status' => 'Active',
            'points_balance' => 200,
            'credit_balance' => 50.00,
            'total_points_earned' => 900,
        ]);

        $category = Category::create(['name' => 'General']);

        $this->productA = Product::create([
            'name' => 'Alpha Rice 1kg',
            'category_id' => $category->id,
            'quantity' => 20,
            'unit_price' => 100.00,
            'unit' => 'bag',
            'status' => 'high',
            'user_id' => $this->managerA->id,
        ]);
    }

    public function test_cashier_only_sees_own_store_members_in_api_list(): void
    {
        Sanctum::actingAs($this->cashierA);
        $responseA = $this->getJson('/api/members');
        $responseA->assertStatus(200);
        $namesA = collect($responseA->json('data'))->pluck('name')->all();
        $this->assertContains('Member Alpha', $namesA);
        $this->assertNotContains('Member Beta', $namesA);

        Sanctum::actingAs($this->cashierB);
        $responseB = $this->getJson('/api/members');
        $responseB->assertStatus(200);
        $namesB = collect($responseB->json('data'))->pluck('name')->all();
        $this->assertContains('Member Beta', $namesB);
        $this->assertNotContains('Member Alpha', $namesB);

        // Manager listing is scoped to their own store too
        Sanctum::actingAs($this->managerA);
        $responseM = $this->getJson('/api/members');
        $responseM->assertStatus(200);
        $namesM = collect($responseM->json('data'))->pluck('name')->all();
        $this->assertContains('Member Alpha', $namesM);
        $this->assertNotContains('Member Beta', $namesM);

        // Admin sees all stores
        Sanctum::actingAs($this->admin);
        $responseAdmin = $this->getJson('/api/members');
        $responseAdmin->assertStatus(200);
        $namesAdmin = collect($responseAdmin->json('data'))->pluck('name')->all();
        $this->assertContains('Member Alpha', $namesAdmin);
        $this->assertContains('Member Beta', $namesAdmin);
    }

    public function test_member_lookup_only_resolves_own_store_member(): void
    {
        Sanctum::actingAs($this->cashierA);

        $found = $this->getJson('/api/members/lookup?code=BAR-ALPHA');
        $found->assertStatus(200);
        $this->assertEquals('Member Alpha', $found->json('data.name'));

        // Another store's member barcode resolves as "not found"
        $notFound = $this->getJson('/api/members/lookup?code=BAR-BETA');
        $notFound->assertStatus(404);

        $notFoundBySlp = $this->getJson('/api/members/lookup?code=SLP-BETA');
        $notFoundBySlp->assertStatus(404);
    }

    public function test_cashier_cannot_checkout_with_other_store_member_but_can_with_own(): void
    {
        Sanctum::actingAs($this->cashierA);

        // Cross-store member: rejected, credit untouched, stock untouched
        $cross = $this->postJson('/api/pos/checkout', [
            'items' => [
                ['product_id' => $this->productA->id, 'quantity' => 1],
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 100.00,
            'member_id' => $this->memberB->id,
        ]);
        $cross->assertStatus(403);
        $this->assertEquals(50.00, (float) $this->memberB->fresh()->credit_balance);
        $this->assertEquals(20, $this->productA->fresh()->quantity);
        $this->assertDatabaseMissing('sales', ['member_id' => $this->memberB->id]);

        // Own-store member: succeeds and spends that member's credit
        $own = $this->postJson('/api/pos/checkout', [
            'items' => [
                ['product_id' => $this->productA->id, 'quantity' => 1],
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 100.00,
            'member_id' => $this->memberA->id,
        ]);
        $own->assertStatus(201);
        // Subtotal 100 - member credit 50 = 50 payable
        $own->assertJsonPath('data.total_amount', '50.00');
        $this->assertEquals(0.00, (float) $this->memberA->fresh()->credit_balance);
    }

    public function test_manager_reports_top_members_only_include_own_store(): void
    {
        $response = $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
        ])->get('/reports');

        $response->assertStatus(200);
        $topMembers = $response->viewData('page')['props']['loyalty']['top_members'];
        $names = collect($topMembers)->pluck('name')->all();

        $this->assertContains('Member Alpha', $names);
        // Member Beta has more points (900 vs 500) and would top an
        // unscoped list — it must not appear in Manager A's report.
        $this->assertNotContains('Member Beta', $names);
    }

    public function test_manager_cannot_export_all_data_but_admin_can(): void
    {
        $managerResponse = $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
        ])->get('/settings/export-data');

        $managerResponse->assertRedirect(route('settings.index'));
        $managerResponse->assertSessionHasErrors(['error']);

        $adminResponse = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
        ])->get('/settings/export-data');

        $adminResponse->assertStatus(200);
    }
}
