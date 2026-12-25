<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Member;
use App\Models\MemberPointTransaction;
use App\Models\Sale;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * PR J — void hardening + ledger guard + search/deactivation fixes
 * (re-audit findings MEDIUM-3/4/5 in the backend stream's numbering).
 *
 *  - void() checked "already voided" on the stale route-bound model
 *    BEFORE opening its transaction and never locked the sale, so two
 *    concurrent voids both restored stock and refunded credit; it also
 *    never recomputed the product status after restoring quantity.
 *  - Web TransactionController::destroy reversed the stock effect of
 *    ANY ledger entry, including POS-sale, void-reversal and purchase
 *    entries — silently desyncing stock from the parent records.
 *  - Sale/Report member search queried members.phone, a column that
 *    does not exist (the field is contact_number) — SQL error on search.
 *  - Deleting a member left their linked login account Active.
 */
class VoidAndLedgerGuardTest extends TestCase
{
    use RefreshDatabase;

    protected $manager;
    protected $cashier;
    protected $category;
    protected $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->create([
            'role' => 'Manager', 'status' => 'Active', 'password' => bcrypt('password123'),
        ]);
        $this->cashier = User::factory()->create([
            'role' => 'Cashier', 'status' => 'Active',
            'created_by' => $this->manager->id, 'password' => bcrypt('password123'),
        ]);
        $this->category = Category::create(['name' => 'Snacks', 'description' => 'x']);
        $this->product = Product::create([
            'name' => 'Potato Chips 100g',
            'category_id' => $this->category->id,
            'quantity' => 2,
            'min_stock' => 5,
            'max_stock' => 50,
            'unit_price' => 45.00,
            'unit' => 'bag',
            'status' => 'low',
            'user_id' => $this->manager->id,
        ]);
    }

    private function checkout(int $qty): Sale
    {
        $token = $this->cashier->createToken('test-token')->plainTextToken;
        $response = $this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->postJson('/api/pos/checkout', [
                'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
                'payment_method' => 'cash',
                'amount_tendered' => 500,
            ]);
        $response->assertStatus(200);
        return Sale::latest('id')->first();
    }

    private function voidAsManager(Sale $sale)
    {
        return $this->actingAs($this->manager, 'sanctum')
            ->postJson("/api/pos/sales/{$sale->id}/void");
    }

    private function webSession(): array
    {
        return [
            'user_id' => $this->manager->id,
            'user_name' => $this->manager->name,
            'user_role' => 'Manager',
        ];
    }

    public function test_void_recomputes_product_status_after_restore(): void
    {
        $sale = $this->checkout(2);
        $this->assertEquals(0, $this->product->refresh()->quantity);
        $this->assertEquals('out', $this->product->status);

        $this->voidAsManager($sale)->assertStatus(200);

        $product = $this->product->refresh();
        $this->assertEquals(2, $product->quantity);
        // 2 <= min_stock 5 -> 'low'; before the fix it stayed 'out'.
        $this->assertEquals('low', $product->status);
    }

    public function test_second_void_is_rejected_and_reverses_nothing_twice(): void
    {
        $sale = $this->checkout(2);
        $this->voidAsManager($sale)->assertStatus(200);
        $this->assertEquals(2, $this->product->refresh()->quantity);

        $this->voidAsManager($sale)->assertStatus(422);
        $this->assertEquals(2, $this->product->refresh()->quantity);
        $this->assertEquals(
            1,
            Transaction::where('notes', "[VOID / Reversal of POS Sale #{$sale->invoice_no}]")->count()
        );
    }

    public function test_manager_cannot_delete_pos_generated_ledger_entry(): void
    {
        $sale = $this->checkout(1);
        $entry = Transaction::where('notes', "[POS Sale Invoice #{$sale->invoice_no}]")->first();
        $this->assertNotNull($entry);
        $quantityBefore = $this->product->refresh()->quantity;

        $response = $this->withSession($this->webSession())
            ->delete("/transactions/{$entry->id}");

        $response->assertSessionHasErrors('error');
        $this->assertDatabaseHas('transactions', ['id' => $entry->id]);
        $this->assertEquals($quantityBefore, $this->product->refresh()->quantity);
        $this->assertEquals('completed', $sale->refresh()->status);
    }

    public function test_manager_cannot_delete_purchase_generated_ledger_entry(): void
    {
        $entry = Transaction::create([
            'product_id' => $this->product->id,
            'user_id' => $this->manager->id,
            'type' => 'stock_in',
            'quantity' => 10,
            'notes' => 'Purchase #7 (Supplier: Test)',
        ]);

        $response = $this->withSession($this->webSession())
            ->delete("/transactions/{$entry->id}");

        $response->assertSessionHasErrors('error');
        $this->assertDatabaseHas('transactions', ['id' => $entry->id]);
    }

    public function test_manager_can_still_delete_a_manual_ledger_entry_and_reverse_it(): void
    {
        $this->product->update(['quantity' => 12]);
        $entry = Transaction::create([
            'product_id' => $this->product->id,
            'user_id' => $this->manager->id,
            'type' => 'stock_in',
            'quantity' => 10,
            'notes' => 'Manual stock-in correction',
        ]);

        $response = $this->withSession($this->webSession())
            ->delete("/transactions/{$entry->id}");

        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('transactions', ['id' => $entry->id]);
        $this->assertEquals(2, $this->product->refresh()->quantity);
    }

    public function test_sales_search_by_member_contact_number_does_not_error(): void
    {
        $member = Member::create([
            'name' => 'Searchable Member',
            'status' => 'Active',
            'created_by' => $this->manager->id,
            'contact_number' => '09171234567',
            'points_balance' => 0,
            'credit_balance' => 0,
            'total_points_earned' => 0,
        ]);
        $sale = $this->checkout(1);
        $sale->update(['member_id' => $member->id]);

        $response = $this->withSession($this->webSession())
            ->get('/sales?search=0917');

        $response->assertStatus(200);
    }

    public function test_deleting_a_member_deactivates_their_login_and_revokes_tokens(): void
    {
        $memberUser = User::factory()->create([
            'role' => 'Member', 'status' => 'Active',
            'created_by' => $this->manager->id, 'password' => bcrypt('password123'),
        ]);
        $memberUser->createToken('phone');
        $member = Member::create([
            'name' => 'Leaving Member',
            'status' => 'Active',
            'created_by' => $this->manager->id,
            'user_id' => $memberUser->id,
            'points_balance' => 0,
            'credit_balance' => 0,
            'total_points_earned' => 0,
        ]);

        $response = $this->withSession($this->webSession())
            ->delete("/members/{$member->id}");

        $response->assertSessionHas('success');
        $this->assertSoftDeleted('members', ['id' => $member->id]);
        $this->assertEquals('Inactive', $memberUser->refresh()->status);
        $this->assertEquals(0, $memberUser->tokens()->count());
    }
}
