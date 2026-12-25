<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductDuplicateMergeTest extends TestCase
{
    use RefreshDatabase;

    protected User $managerA;
    protected User $managerB;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->managerA = User::factory()->create([
            'name' => 'Manager Store Alpha',
            'email' => 'manager.alpha@smart.stock',
            'role' => 'Manager',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->managerB = User::factory()->create([
            'name' => 'Manager Store Beta',
            'email' => 'manager.beta@smart.stock',
            'role' => 'Manager',
            'status' => 'Active',
            'password' => bcrypt('password123'),
        ]);

        $this->category = Category::create([
            'name' => 'General Goods',
            'description' => 'General merchandise',
        ]);
    }

    private function productPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Merge Test Cola 1L',
            'category_id' => $this->category->id,
            'quantity' => 10,
            'unit_price' => 65.00,
            'unit' => 'bottle',
            'barcode' => '4800012345678',
        ], $overrides);
    }

    private function createExistingProduct(User $owner, array $overrides = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Merge Test Cola 1L',
            'category_id' => $this->category->id,
            'quantity' => 10,
            'unit_price' => 65.00,
            'unit' => 'bottle',
            'barcode' => '4800012345678',
            'user_id' => $owner->id,
        ], $overrides));
    }

    public function test_adding_product_with_same_barcode_adds_quantity_instead_of_duplicating(): void
    {
        Sanctum::actingAs($this->managerA);
        $existing = $this->createExistingProduct($this->managerA);

        $response = $this->postJson('/api/products', $this->productPayload(['quantity' => 5]));

        $response->assertStatus(200);
        $response->assertJsonPath('merged', true);
        $response->assertJsonPath('data.id', $existing->id);

        $this->assertSame(1, Product::where('user_id', $this->managerA->id)->count());
        $this->assertSame(15, $existing->fresh()->quantity);
        $this->assertDatabaseHas('transactions', [
            'product_id' => $existing->id,
            'user_id' => $this->managerA->id,
            'type' => 'stock_in',
            'quantity' => 5,
            'notes' => 'Restock via duplicate product add (same barcode)',
        ]);
    }

    public function test_adding_product_with_same_name_adds_quantity_instead_of_duplicating(): void
    {
        Sanctum::actingAs($this->managerA);
        // Existing product has no barcode; the duplicate add uses a
        // different case/spacing and brings the barcode with it.
        $existing = $this->createExistingProduct($this->managerA, ['barcode' => null]);

        $response = $this->postJson('/api/products', $this->productPayload([
            'name' => '  merge test cola 1l ',
            'quantity' => 7,
        ]));

        $response->assertStatus(200);
        $response->assertJsonPath('merged', true);
        $response->assertJsonPath('data.id', $existing->id);

        $this->assertSame(1, Product::where('user_id', $this->managerA->id)->count());
        $fresh = $existing->fresh();
        $this->assertSame(17, $fresh->quantity);
        // The existing product adopts the barcode it did not have yet.
        $this->assertSame('4800012345678', $fresh->barcode);
        $this->assertDatabaseHas('transactions', [
            'product_id' => $existing->id,
            'type' => 'stock_in',
            'quantity' => 7,
            'notes' => 'Restock via duplicate product add (same name)',
        ]);
    }

    public function test_same_barcode_in_another_store_still_creates_its_own_product(): void
    {
        $this->createExistingProduct($this->managerA);

        Sanctum::actingAs($this->managerB);
        $response = $this->postJson('/api/products', $this->productPayload(['quantity' => 3]));

        $response->assertStatus(201);
        $this->assertSame(3, Product::where('user_id', $this->managerB->id)->firstOrFail()->quantity);
        // Store Alpha's product is untouched.
        $this->assertSame(10, Product::where('user_id', $this->managerA->id)->firstOrFail()->quantity);
    }

    public function test_same_name_in_another_store_still_creates_its_own_product(): void
    {
        $this->createExistingProduct($this->managerA, ['barcode' => null]);

        Sanctum::actingAs($this->managerB);
        $response = $this->postJson('/api/products', $this->productPayload(['barcode' => null, 'quantity' => 4]));

        $response->assertStatus(201);
        $this->assertSame(1, Product::where('user_id', $this->managerB->id)->count());
        $this->assertSame(10, Product::where('user_id', $this->managerA->id)->firstOrFail()->quantity);
    }

    public function test_new_product_still_creates_normally_with_initial_stock_log(): void
    {
        Sanctum::actingAs($this->managerA);

        $response = $this->postJson('/api/products', $this->productPayload(['quantity' => 12]));

        $response->assertStatus(201);
        $product = Product::where('user_id', $this->managerA->id)->firstOrFail();
        $this->assertSame(12, $product->quantity);
        $this->assertDatabaseHas('transactions', [
            'product_id' => $product->id,
            'type' => 'stock_in',
            'quantity' => 12,
            'notes' => 'Initial stock (new product)',
        ]);
    }

    public function test_web_adding_product_with_same_barcode_merges_instead_of_failing(): void
    {
        $existing = $this->createExistingProduct($this->managerA);

        $response = $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
        ])->post('/products', $this->productPayload(['quantity' => 6]));

        $response->assertRedirect(route('products.index'));
        $response->assertSessionHas('success');

        $this->assertSame(1, Product::where('user_id', $this->managerA->id)->count());
        $this->assertSame(16, $existing->fresh()->quantity);
        $this->assertDatabaseHas('transactions', [
            'product_id' => $existing->id,
            'type' => 'stock_in',
            'quantity' => 6,
            'notes' => 'Restock via duplicate product add (same barcode)',
        ]);
    }

    public function test_web_adding_product_with_same_name_merges_instead_of_duplicating(): void
    {
        $existing = $this->createExistingProduct($this->managerA, ['barcode' => null]);

        $response = $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
        ])->post('/products', $this->productPayload(['barcode' => null, 'quantity' => 2]));

        $response->assertRedirect(route('products.index'));
        $response->assertSessionHas('success');

        $this->assertSame(1, Product::where('user_id', $this->managerA->id)->count());
        $this->assertSame(12, $existing->fresh()->quantity);
        $this->assertSame(1, Transaction::where('product_id', $existing->id)->where('type', 'stock_in')->count());
    }
}
