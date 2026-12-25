<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Member;
use App\Models\Product;
use App\Models\User;
use App\Notifications\MemberPurchaseNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MemberPurchaseReflectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_purchase_reflects_in_history_and_triggers_notification(): void
    {
        Notification::fake();

        // 1. Create Cashier user
        $cashier = User::factory()->create([
            'role' => 'Cashier',
            'status' => 'Active',
        ]);

        // 2. Create Member user and linked Member model
        $memberUser = User::factory()->create([
            'role' => 'Member',
            'status' => 'Active',
            'email' => 'member.test@example.com',
        ]);

        $member = Member::create([
            'user_id' => $memberUser->id,
            'name' => $memberUser->name,
            'slp_id' => 'SLP-TEST-001',
            'status' => 'Active',
            'points_balance' => 0,
            'credit_balance' => 0,
            'total_points_earned' => 0,
        ]);

        // 3. Create Product
        $category = Category::create(['name' => 'General']);
        $product = Product::create([
            'name' => 'Test Item',
            'category_id' => $category->id,
            'quantity' => 50,
            'unit_price' => 100.00,
            'unit' => 'pcs',
            'status' => 'good',
        ]);

        // 4. Cashier checks out with member attached
        Sanctum::actingAs($cashier);
        $checkoutResponse = $this->postJson('/api/pos/checkout', [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'payment_method' => 'cash',
            'amount_tendered' => 200.00,
            'member_id' => $member->id,
        ]);

        $checkoutResponse->assertStatus(201);
        $saleId = $checkoutResponse->json('data.id');

        // Verify points earned
        $member->refresh();
        $this->assertEquals(200, $member->points_balance);
        $this->assertEquals(200, $member->total_points_earned);

        // Verify notification was sent to member user
        Notification::assertSentTo(
            $memberUser,
            MemberPurchaseNotification::class,
            function ($notification) use ($saleId) {
                return $notification->sale->id === $saleId && $notification->pointsEarned === 200;
            }
        );

        // 5. Member logs in and calls /api/member/me
        Sanctum::actingAs($memberUser);
        $meResponse = $this->getJson('/api/member/me');

        $meResponse->assertStatus(200);
        $meResponse->assertJsonPath('data.member.points_balance', 200);
        $meResponse->assertJsonPath('data.history.data.0.id', $saleId);
        $meResponse->assertJsonPath('data.history.data.0.total_amount', '200.00');
        $this->assertNotEmpty($meResponse->json('data.history.data.0.items'));
    }

    public function test_member_is_forbidden_from_transactions_and_receives_no_inventory_alerts(): void
    {
        $memberUser = User::factory()->create([
            'role' => 'Member',
            'status' => 'Active',
        ]);

        // Create an expiring/low stock product that would generate notifications
        $category = Category::create(['name' => 'General']);
        Product::create([
            'name' => 'Low Item',
            'category_id' => $category->id,
            'quantity' => 1,
            'min_stock' => 10,
            'unit_price' => 50.00,
            'unit' => 'pcs',
            'status' => 'low',
            'expiry_date' => now()->addDays(2),
        ]);

        Sanctum::actingAs($memberUser);

        // 1. Transactions endpoint must deny access to Member
        $txResponse = $this->getJson('/api/transactions');
        $txResponse->assertStatus(403);

        // 2. Notifications endpoint must return empty list for Member
        $notifResponse = $this->getJson('/api/notifications');
        $notifResponse->assertStatus(200);
        $notifResponse->assertJson([
            'success' => true,
            'data' => [],
        ]);

        // 3. Notification count endpoint must return 0 for Member
        $countResponse = $this->getJson('/api/notifications/count');
        $countResponse->assertStatus(200);
        $countResponse->assertJson([
            'success' => true,
            'data' => [
                'count' => 0,
                'low_stock_count' => 0,
                'expiring_count' => 0,
            ],
        ]);
    }

    public function test_cashier_and_staff_accounts_are_excluded_from_member_api(): void
    {
        $cashier = User::factory()->create([
            'role' => 'Cashier',
            'status' => 'Active',
            'name' => 'Cashier Bob',
        ]);

        $memberUser = User::factory()->create([
            'role' => 'Member',
            'status' => 'Active',
            'name' => 'Customer Alice',
        ]);

        Member::create([
            'user_id' => $memberUser->id,
            'name' => $memberUser->name,
            'slp_id' => 'SLP-ALICE',
            'status' => 'Active',
            'points_balance' => 10,
            'credit_balance' => 5.00,
        ]);

        Member::create([
            'user_id' => $cashier->id,
            'name' => $cashier->name,
            'slp_id' => 'SLP-CASHIER',
            'status' => 'Active',
            'points_balance' => 0,
            'credit_balance' => 0,
        ]);

        Sanctum::actingAs($cashier);

        $response = $this->getJson('/api/members');
        $response->assertStatus(200);

        $memberNames = collect($response->json('data'))->pluck('name')->all();
        $this->assertContains('Customer Alice', $memberNames);
        $this->assertNotContains('Cashier Bob', $memberNames);
    }
}
