<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\PushToken;
use App\Notifications\StockAlertNotification;
use App\Services\PushNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

/**
 * PR I — tenant fail-closed + push scoping (re-audit findings HIGH-1,
 * MEDIUM-2, LOW-7).
 *
 * Product::scopeForUser returned the UNSCOPED query whenever the actor's
 * store could not be resolved (no user, Cashier/Staff with created_by
 * null, Member without created_by), and belongsToStoreOf returned true
 * on the same edges — a legacy unassigned account could read and act on
 * every store's catalog. Push alerts went to every store's devices, and
 * full Expo push tokens were serialized to the Settings page.
 */
class TenantFailClosedTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $managerA;
    protected $managerB;
    protected $cashierA;        // created_by = managerA
    protected $unassigned;      // Cashier, created_by = null (legacy)
    protected $memberNoCreator; // Member role user, created_by = null
    protected $productA;
    protected $productB;

    protected function setUp(): void
    {
        parent::setUp();

        $mk = fn (array $attrs) => User::factory()->create(array_merge([
            'status' => 'Active', 'password' => bcrypt('password123'),
        ], $attrs));

        $this->admin = $mk(['role' => 'Admin']);
        $this->managerA = $mk(['role' => 'Manager']);
        $this->managerB = $mk(['role' => 'Manager']);
        $this->cashierA = $mk(['role' => 'Cashier', 'created_by' => $this->managerA->id]);
        $this->unassigned = $mk(['role' => 'Cashier', 'created_by' => null]);
        $this->memberNoCreator = $mk(['role' => 'Member', 'created_by' => null]);

        $category = Category::create(['name' => 'Snacks', 'description' => 'x']);
        $base = [
            'category_id' => $category->id, 'quantity' => 20, 'min_stock' => 5,
            'max_stock' => 50, 'unit_price' => 45.00, 'unit' => 'bag', 'status' => 'high',
        ];
        $this->productA = Product::create($base + ['name' => 'Store A Chips', 'user_id' => $this->managerA->id]);
        $this->productB = Product::create($base + ['name' => 'Store B Chips', 'user_id' => $this->managerB->id]);
    }

    public function test_scope_still_scopes_normal_actors(): void
    {
        $this->assertEquals([$this->productA->id], Product::forUser($this->managerA)->pluck('id')->all());
        $this->assertEquals([$this->productB->id], Product::forUser($this->managerB)->pluck('id')->all());
        $this->assertEquals([$this->productA->id], Product::forUser($this->cashierA)->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            [$this->productA->id, $this->productB->id],
            Product::forUser($this->admin)->pluck('id')->all()
        );
    }

    public function test_scope_fails_closed_for_unassigned_cashier(): void
    {
        $ids = Product::forUser($this->unassigned)->pluck('id')->all();
        $this->assertNotContains($this->productA->id, $ids);
        $this->assertNotContains($this->productB->id, $ids);
    }

    public function test_scope_fails_closed_for_member_without_creator(): void
    {
        $ids = Product::forUser($this->memberNoCreator)->pluck('id')->all();
        $this->assertNotContains($this->productA->id, $ids);
        $this->assertNotContains($this->productB->id, $ids);
    }

    public function test_api_product_index_hides_other_stores_from_unassigned_cashier(): void
    {
        $token = $this->unassigned->createToken('test-token')->plainTextToken;
        $response = $this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->getJson('/api/products');
        $response->assertStatus(200);
        $data = $response->json('data.data') ?? $response->json('data') ?? [];
        $ids = collect($data)->pluck('id')->all();
        $this->assertNotContains($this->productA->id, $ids);
        $this->assertNotContains($this->productB->id, $ids);
    }

    public function test_belongs_to_store_of_fails_closed_on_actor_edges(): void
    {
        $this->assertFalse($this->productA->belongsToStoreOf($this->unassigned));
        $this->assertFalse($this->productA->belongsToStoreOf($this->memberNoCreator));
        // Sanity: the normal paths still answer correctly.
        $this->assertTrue($this->productA->belongsToStoreOf($this->cashierA));
        $this->assertTrue($this->productA->belongsToStoreOf($this->managerA));
        $this->assertTrue($this->productA->belongsToStoreOf($this->admin));
        $this->assertFalse($this->productA->belongsToStoreOf($this->managerB));
    }

    private function giveToken(User $user): void
    {
        PushToken::create([
            'user_id' => $user->id,
            'token' => 'ExponentPushToken[user-' . $user->id . ']',
            'device_type' => 'android',
            'device_name' => 'Test Phone',
            'is_active' => true,
        ]);
    }

    public function test_stock_alert_goes_only_to_the_products_store_and_admin(): void
    {
        Notification::fake();
        foreach ([$this->admin, $this->managerA, $this->cashierA, $this->managerB] as $u) {
            $this->giveToken($u);
        }

        $product = Product::create([
            'name' => 'Low Stock Item', 'category_id' => $this->productA->category_id,
            'quantity' => 0, 'min_stock' => 5, 'max_stock' => 50,
            'unit_price' => 10.00, 'unit' => 'pc', 'status' => 'out',
            'user_id' => $this->managerA->id,
        ]);

        PushNotificationService::checkAndNotifyStockTransition($product, 100);

        Notification::assertSentTo($this->admin, StockAlertNotification::class);
        Notification::assertSentTo($this->managerA, StockAlertNotification::class);
        Notification::assertSentTo($this->cashierA, StockAlertNotification::class);
        Notification::assertNotSentTo($this->managerB, StockAlertNotification::class);
    }

    public function test_push_token_never_serializes_but_preview_does(): void
    {
        $token = PushToken::create([
            'user_id' => $this->managerA->id,
            'token' => 'ExponentPushToken[abcdefghijklmnopqrstuvwxyz]',
            'device_type' => 'android',
            'device_name' => 'Test Phone',
            'is_active' => true,
        ]);

        $array = $token->toArray();
        $this->assertArrayNotHasKey('token', $array);
        $this->assertEquals('ExponentPushToken[abcdef...', $array['token_preview']);
        // Attribute access for the sending code paths is unaffected.
        $this->assertEquals('ExponentPushToken[abcdefghijklmnopqrstuvwxyz]', $token->token);
    }
}
