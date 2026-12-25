<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Member;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * PR F — web frontend integrity.
 *
 * - flash 'error'/'info' are shared with Inertia (only 'success' was, so
 *   every controller error flash vanished silently) and toasted.
 * - Route shadowing fixed: transactions/export and members/lookup were
 *   defined after their {id} wildcards and 404'd.
 * - /users/{id} redirected to the edit page instead of rendering the
 *   missing Users/Show component; /design-test (missing page) removed.
 * - Web POS retired: its routes are gone (mobile API POS is the register).
 * - The missing POST /notifications/{id}/read endpoint now exists.
 * - Products serialize total_price (the Show page rendered ₱NaN without).
 * - Dashboard no longer computes the three props its template never used.
 */
class WebFrontendIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'Admin', 'status' => 'Active', 'password' => bcrypt('password123'),
        ]);
        $this->manager = User::factory()->create([
            'role' => 'Manager', 'status' => 'Active', 'password' => bcrypt('password123'),
        ]);
    }

    private function webAs(User $user, array $extraSession = [])
    {
        return $this->withSession(array_merge([
            'user_id' => $user->id,
            'user_role' => $user->role,
            'user_name' => $user->name,
        ], $extraSession));
    }

    private function makeProduct(array $attrs = []): Product
    {
        $category = Category::firstOrCreate(['name' => 'Web Test Cat'], ['description' => 'x']);
        return Product::create(array_merge([
            'name' => 'Web Test Product',
            'category_id' => $category->id,
            'quantity' => 10,
            'min_stock' => 5,
            'max_stock' => 100,
            'unit_price' => 12.50,
            'unit' => 'pc',
            'status' => 'medium',
            'user_id' => $this->manager->id,
        ], $attrs));
    }

    public function test_error_and_info_flashes_are_shared_with_pages(): void
    {
        $response = $this->webAs($this->manager, [
            'error' => 'Something failed visibly',
            'info' => 'For your information',
        ])->get('/dashboard');

        $response->assertInertia(fn (Assert $page) => $page
            ->where('flash.error', 'Something failed visibly')
            ->where('flash.info', 'For your information')
        );
    }

    public function test_transactions_export_route_is_not_shadowed_by_the_wildcard(): void
    {
        $response = $this->webAs($this->manager)->get('/transactions/export');
        $response->assertStatus(200);
    }

    public function test_members_lookup_route_is_not_shadowed_by_the_resource(): void
    {
        Member::create([
            'name' => 'Lookup Member',
            'barcode' => 'WEB-LK-1',
            'status' => 'Active',
            'created_by' => $this->manager->id,
            'points_balance' => 0,
            'credit_balance' => 0,
            'total_points_earned' => 0,
        ]);

        // Missing code → the lookup's own 422 (before the fix, the resource
        // {member} binding swallowed "lookup" and this was a 404).
        $noCode = $this->webAs($this->manager)->getJson('/members/lookup');
        $noCode->assertStatus(422);

        $found = $this->webAs($this->manager)->getJson('/members/lookup?code=WEB-LK-1');
        $found->assertStatus(200);
        $found->assertJsonPath('success', true);
        $found->assertJsonPath('data.name', 'Lookup Member');
    }

    public function test_user_show_redirects_to_the_edit_page(): void
    {
        $cashier = User::factory()->create([
            'role' => 'Cashier', 'status' => 'Active',
            'password' => bcrypt('password123'), 'created_by' => $this->manager->id,
        ]);

        $response = $this->webAs($this->admin)->get("/users/{$cashier->id}");
        $response->assertRedirect("/users/{$cashier->id}/edit");
    }

    public function test_design_test_route_is_removed(): void
    {
        $this->get('/design-test')->assertStatus(404);
    }

    public function test_web_pos_routes_are_retired(): void
    {
        $this->webAs($this->manager)->get('/pos')->assertStatus(404);
        $this->webAs($this->manager)->post('/pos/checkout', [])->assertStatus(404);
    }

    public function test_notification_mark_as_read_endpoint_works(): void
    {
        $product = $this->makeProduct(['name' => 'Low Beans', 'quantity' => 1, 'status' => 'low']);

        $before = $this->webAs($this->manager)->getJson('/notifications');
        $before->assertStatus(200);
        $this->assertEquals(1, $before->json('count'));

        $mark = $this->webAs($this->manager)->postJson("/notifications/low_stock_{$product->id}/read");
        $mark->assertStatus(200);
        $mark->assertJsonPath('success', true);

        $after = $this->webAs($this->manager)->getJson('/notifications');
        $this->assertNotNull($after->json('notifications.0.read_at'), 'Notification must report its read timestamp');

        $count = $this->webAs($this->manager)->getJson('/notifications/count');
        $this->assertEquals(0, $count->json('count'), 'Read notification must leave the unread count');
    }

    public function test_product_serializes_total_price(): void
    {
        $product = $this->makeProduct(['quantity' => 4, 'unit_price' => 12.50]);
        $this->assertEquals(50.0, (float) $product->fresh()->toArray()['total_price']);
    }

    public function test_dashboard_renders_without_the_removed_props(): void
    {
        $response = $this->webAs($this->manager)->get('/dashboard');
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->missing('todayTransactions')
            ->missing('todayPosRevenue')
            ->missing('todayPosInvoicesCount')
            ->has('totalItems')
            ->has('staffActivity')
        );
    }

    public function test_quick_stock_in_contract_the_fixed_form_now_sends(): void
    {
        $product = $this->makeProduct(['quantity' => 10]);

        $response = $this->webAs($this->manager)->post('/transactions', [
            'product_id' => $product->id,
            'type' => 'stock_in',
            'quantity' => 5,
            'notes' => 'Quick stock in',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertEquals(15, $product->refresh()->quantity);
    }
}
