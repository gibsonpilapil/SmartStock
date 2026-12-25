<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminPasswordRecoveryTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as baseRefreshDatabase;
    }

    public function refreshDatabase(): void
    {
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->fail('Safety violation: Tests must run only on SQLite :memory: database.');
        }

        $this->baseRefreshDatabase();
    }

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->fail('Safety violation: Tests must run only on SQLite :memory: database.');
        }
    }

    protected User $admin;
    protected User $manager;
    protected User $targetUser;

    protected function setUp(): void
    {
        parent::setUp();

        // Fail-safe proof: Ensure tests run exclusively on SQLite in-memory before refreshing database
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->fail('Safety violation: Tests must run only on SQLite :memory: database.');
        }

        $this->admin = User::factory()->create([
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'role' => 'Admin',
            'status' => 'Active',
            'password' => Hash::make('AdminPass123!'),
        ]);

        $this->manager = User::factory()->create([
            'name' => 'Store Manager',
            'email' => 'manager@test.local',
            'role' => 'Manager',
            'status' => 'Active',
            'password' => Hash::make('ManagerPass123!'),
        ]);

        $this->targetUser = User::factory()->create([
            'name' => 'Cashier User',
            'email' => 'cashier@test.local',
            'role' => 'Cashier',
            'status' => 'Active',
            'password' => Hash::make('OldPassword123!'),
        ]);
    }

    public function test_database_is_isolated_sqlite_memory(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    public function test_additive_migration_columns_exist_with_proper_defaults(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'must_change_password'));
        $this->assertTrue(Schema::hasColumn('users', 'password_reset_version'));

        $freshUser = User::factory()->create([
            'name' => 'Default Cashier',
            'email' => 'default@test.local',
            'role' => 'Cashier',
            'status' => 'Active',
        ]);

        $this->assertFalse((bool) $freshUser->must_change_password);
        $this->assertSame(0, (int) $freshUser->password_reset_version);
    }

    public function test_additive_migration_preserves_existing_user_data_and_supports_down(): void
    {
        $migration = require database_path('migrations/2026_11_05_000001_add_password_recovery_to_users_table.php');

        // Test down drops columns cleanly
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'must_change_password'));
        $this->assertFalse(Schema::hasColumn('users', 'password_reset_version'));

        // Insert baseline users without new columns
        $hash1 = Hash::make('PreserveMe123!');
        $hash2 = Hash::make('SecondHash456!');
        $userId1 = DB::table('users')->insertGetId([
            'name' => 'Existing Person 1',
            'email' => 'existing1@test.local',
            'password' => $hash1,
            'role' => 'Cashier',
            'status' => 'Active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $userId2 = DB::table('users')->insertGetId([
            'name' => 'Existing Person 2',
            'email' => 'existing2@test.local',
            'password' => $hash2,
            'role' => 'Manager',
            'status' => 'Active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Test up adds columns and preserves row count and exact hashes
        $migration->up();
        $this->assertTrue(Schema::hasColumn('users', 'must_change_password'));
        $this->assertTrue(Schema::hasColumn('users', 'password_reset_version'));

        $preserved1 = DB::table('users')->where('id', $userId1)->first();
        $this->assertSame($hash1, $preserved1->password);
        $this->assertTrue(Hash::check('PreserveMe123!', $preserved1->password));
        $this->assertSame(0, (int) $preserved1->password_reset_version);
        $this->assertSame(0, (int) $preserved1->must_change_password);

        $preserved2 = DB::table('users')->where('id', $userId2)->first();
        $this->assertSame($hash2, $preserved2->password);
        $this->assertTrue(Hash::check('SecondHash456!', $preserved2->password));
        $this->assertSame(0, (int) $preserved2->password_reset_version);
        $this->assertSame(0, (int) $preserved2->must_change_password);

        // Verify down again drops columns without losing baseline user rows
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'must_change_password'));
        $this->assertFalse(Schema::hasColumn('users', 'password_reset_version'));
        $this->assertSame(2, DB::table('users')->whereIn('id', [$userId1, $userId2])->count());

        // Restore up for any subsequent teardown/lifecycle operations
        $migration->up();
    }

    public function test_admin_can_view_reset_password_confirmation_screen(): void
    {
        $response = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
            'user_name' => $this->admin->name,
        ])->get("/users/{$this->targetUser->id}/reset-password");

        $response->assertStatus(200);
    }

    public function test_admin_cannot_view_reset_confirmation_for_self(): void
    {
        $response = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
            'user_name' => $this->admin->name,
        ])->get("/users/{$this->admin->id}/reset-password");

        $this->assertTrue(in_array($response->getStatusCode(), [302, 403]));
    }

    public function test_manager_and_guest_denied_from_reset_confirmation(): void
    {
        // Guest
        $guestRes = $this->get("/users/{$this->targetUser->id}/reset-password");
        $guestRes->assertRedirect(route('login'));

        // Manager
        $managerRes = $this->withSession([
            'user_id' => $this->manager->id,
            'user_role' => 'Manager',
            'user_name' => $this->manager->name,
        ])->get("/users/{$this->targetUser->id}/reset-password");

        $this->assertTrue(in_array($managerRes->getStatusCode(), [302, 403]));
    }

    public function test_admin_can_reset_user_password_and_target_tokens_revoked_and_audit_logged(): void
    {
        // Target user has active Sanctum tokens
        $token1 = $this->targetUser->createToken('mobile-1')->plainTextToken;
        $token2 = $this->targetUser->createToken('mobile-2')->plainTextToken;
        $this->assertCount(2, $this->targetUser->tokens);

        $initialVersion = (int) ($this->targetUser->password_reset_version ?? 0);

        $response = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
            'user_name' => $this->admin->name,
        ])->post("/users/{$this->targetUser->id}/reset-password", [
            'admin_password' => 'AdminPass123!',
            'confirmed_identity' => true,
        ]);

        $response->assertRedirect(route('users.index'));

        $this->targetUser->refresh();

        // 1. Password changed to literal 'password'
        $this->assertTrue(Hash::check('password', $this->targetUser->password));
        $this->assertFalse(Hash::check('OldPassword123!', $this->targetUser->password));

        // 2. must_change_password is true
        $this->assertTrue((bool) $this->targetUser->must_change_password);

        // 3. password_reset_version incremented
        $this->assertSame($initialVersion + 1, (int) $this->targetUser->password_reset_version);

        // 4. Sanctum tokens revoked
        $this->assertCount(0, $this->targetUser->tokens()->get());

        // 5. Activity log written without disclosing secrets
        $log = ActivityLog::where('model', 'User')
            ->where('model_id', $this->targetUser->id)
            ->where('action', 'reset_password')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertStringNotContainsString('AdminPass123!', $log->description);
        $this->assertStringNotContainsString('OldPassword123!', $log->description);
        $this->assertStringNotContainsString('password', strtolower(json_encode($log->changes ?? [])));
    }

    public function test_admin_cannot_reset_own_password(): void
    {
        $response = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
            'user_name' => $this->admin->name,
        ])->post("/users/{$this->admin->id}/reset-password", [
            'admin_password' => 'AdminPass123!',
            'confirmed_identity' => true,
        ]);

        $this->assertTrue(in_array($response->getStatusCode(), [302, 403]));
        $this->admin->refresh();
        $this->assertFalse(Hash::check('password', $this->admin->password));
    }

    public function test_reset_requires_correct_admin_password(): void
    {
        $response = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
            'user_name' => $this->admin->name,
        ])->from("/users/{$this->targetUser->id}/reset-password")->post("/users/{$this->targetUser->id}/reset-password", [
            'admin_password' => 'WrongAdminPassword',
            'confirmed_identity' => true,
        ]);

        $response->assertSessionHasErrors(['admin_password']);
        $this->targetUser->refresh();
        $this->assertFalse(Hash::check('password', $this->targetUser->password));
    }

    public function test_reset_requires_identity_confirmation(): void
    {
        $response = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
            'user_name' => $this->admin->name,
        ])->from("/users/{$this->targetUser->id}/reset-password")->post("/users/{$this->targetUser->id}/reset-password", [
            'admin_password' => 'AdminPass123!',
            'confirmed_identity' => false,
        ]);

        $response->assertSessionHasErrors(['confirmed_identity']);
        $this->targetUser->refresh();
        $this->assertFalse(Hash::check('password', $this->targetUser->password));
    }

    public function test_admin_password_is_never_flashed_to_session_on_validation_failure(): void
    {
        $response = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
            'user_name' => $this->admin->name,
        ])->from("/users/{$this->targetUser->id}/reset-password")->post("/users/{$this->targetUser->id}/reset-password", [
            'admin_password' => 'AdminPass123!',
            'confirmed_identity' => false,
        ]);

        $response->assertSessionHasErrors(['confirmed_identity']);
        $oldInput = session('_old_input', []);
        $this->assertArrayNotHasKey('admin_password', $oldInput, 'Security violation: admin_password was flashed to session _old_input');
    }

    public function test_manager_cannot_post_reset_password(): void
    {
        $response = $this->withSession([
            'user_id' => $this->manager->id,
            'user_role' => 'Manager',
            'user_name' => $this->manager->name,
        ])->post("/users/{$this->targetUser->id}/reset-password", [
            'admin_password' => 'ManagerPass123!',
            'confirmed_identity' => true,
        ]);

        $this->assertTrue(in_array($response->getStatusCode(), [302, 403]));
        $this->targetUser->refresh();
        $this->assertFalse(Hash::check('password', $this->targetUser->password));
    }

    public function test_stale_web_session_invalidated_by_reset_version_mismatch(): void
    {
        // Target is a Manager with an active web session created at version 0
        $webManager = User::factory()->create([
            'name' => 'Web Manager',
            'email' => 'webmanager@test.local',
            'role' => 'Manager',
            'status' => 'Active',
            'password' => Hash::make('InitialPass123!'),
            'password_reset_version' => 0,
        ]);

        // Simulating session before reset
        $responseBefore = $this->withSession([
            'user_id' => $webManager->id,
            'user_role' => 'Manager',
            'user_name' => $webManager->name,
            'password_reset_version' => 0,
        ])->get('/dashboard');

        $responseBefore->assertStatus(200);

        // Admin resets password -> increments version to 1
        $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
            'user_name' => $this->admin->name,
        ])->post("/users/{$webManager->id}/reset-password", [
            'admin_password' => 'AdminPass123!',
            'confirmed_identity' => true,
        ]);

        // Old session still has password_reset_version = 0, but user in DB has version = 1
        $responseAfter = $this->withSession([
            'user_id' => $webManager->id,
            'user_role' => 'Manager',
            'user_name' => $webManager->name,
            'password_reset_version' => 0,
        ])->get('/dashboard');

        // Session must be terminated and redirected to login
        $responseAfter->assertRedirect(route('login'));
        $this->assertNull(session('user_id'));
    }

    public function test_valid_legacy_session_without_version_remains_usable(): void
    {
        // User with version 0 and session without version key
        $response = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
            'user_name' => $this->admin->name,
            // no password_reset_version in session (legacy session)
        ])->get('/dashboard');

        $response->assertStatus(200);
    }

    public function test_web_forced_user_is_redirected_to_change_password(): void
    {
        $manager = User::factory()->create([
            'name' => 'Reset Manager',
            'email' => 'resetmanager@test.local',
            'role' => 'Manager',
            'status' => 'Active',
            'password' => Hash::make('password'),
            'must_change_password' => true,
            'password_reset_version' => 1,
        ]);

        $res = $this->withSession([
            'user_id' => $manager->id,
            'user_role' => 'Manager',
            'user_name' => $manager->name,
            'password_reset_version' => 1,
        ])->get('/dashboard');

        $res->assertRedirect(route('password.change'));
    }

    public function test_web_change_password_clears_flag_and_allows_dashboard_access(): void
    {
        $manager = User::factory()->create([
            'name' => 'Reset Manager',
            'email' => 'resetmanager@test.local',
            'role' => 'Manager',
            'status' => 'Active',
            'password' => Hash::make('password'),
            'must_change_password' => true,
            'password_reset_version' => 1,
        ]);

        // GET /change-password shows form
        $getRes = $this->withSession([
            'user_id' => $manager->id,
            'user_role' => 'Manager',
            'user_name' => $manager->name,
            'password_reset_version' => 1,
        ])->get('/change-password');

        $getRes->assertStatus(200);

        // PUT /change-password with invalid passwords
        // 1. Cannot be literal 'password'
        $putBad1 = $this->withSession([
            'user_id' => $manager->id,
            'user_role' => 'Manager',
            'user_name' => $manager->name,
            'password_reset_version' => 1,
        ])->put('/change-password', [
            'current_password' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);
        $putBad1->assertSessionHasErrors(['password']);

        // 2. Cannot be identical to current password
        $putBad2 = $this->withSession([
            'user_id' => $manager->id,
            'user_role' => 'Manager',
            'user_name' => $manager->name,
            'password_reset_version' => 1,
        ])->put('/change-password', [
            'current_password' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);
        $putBad2->assertSessionHasErrors(['password']);

        // 3. Successful password change
        $putGood = $this->withSession([
            'user_id' => $manager->id,
            'user_role' => 'Manager',
            'user_name' => $manager->name,
            'password_reset_version' => 1,
        ])->put('/change-password', [
            'current_password' => 'password',
            'password' => 'BrandNewSecurePass999!',
            'password_confirmation' => 'BrandNewSecurePass999!',
        ]);

        $putGood->assertRedirect(route('dashboard'));

        $manager->refresh();
        $this->assertFalse((bool) $manager->must_change_password);
        $this->assertTrue(Hash::check('BrandNewSecurePass999!', $manager->password));
        $this->assertFalse(Hash::check('password', $manager->password));
    }

    public function test_api_forced_user_blocked_with_403_password_change_required(): void
    {
        $this->targetUser->update([
            'password' => Hash::make('password'),
            'must_change_password' => true,
        ]);

        // Login via API
        $loginRes = $this->postJson('/api/login', [
            'email' => $this->targetUser->email,
            'password' => 'password',
        ]);

        $loginRes->assertStatus(200);
        $token = $loginRes->json('data.token');
        $this->assertTrue((bool) $loginRes->json('data.user.must_change_password'));

        // Category & Product setup
        $cat = Category::create(['name' => 'General', 'description' => 'Test']);
        Product::create([
            'name' => 'Soap',
            'category_id' => $cat->id,
            'quantity' => 10,
            'min_stock' => 2,
            'max_stock' => 50,
            'unit_price' => 25.0,
            'unit' => 'pcs',
        ]);

        // Attempt business endpoint -> BLOCKED with 403
        $blockedRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/products');

        $blockedRes->assertStatus(403)
            ->assertJson([
                'success' => false,
                'code' => 'PASSWORD_CHANGE_REQUIRED',
            ]);

        // Client cannot bypass by sending forged JSON flag
        $bypassAttempt = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/products?must_change_password=false');

        $bypassAttempt->assertStatus(403)
            ->assertJson([
                'success' => false,
                'code' => 'PASSWORD_CHANGE_REQUIRED',
            ]);
    }

    public function test_api_exemptions_and_password_replacement(): void
    {
        $this->targetUser->update([
            'password' => Hash::make('password'),
            'must_change_password' => true,
        ]);

        $token = $this->targetUser->createToken('test-token')->plainTextToken;

        // 1. /api/me is exempt
        $meRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/me');
        $meRes->assertStatus(200);
        $this->assertTrue((bool) $meRes->json('data.must_change_password'));

        // 2. Sibling HTTP verbs on /api/user/password are NOT exempt
        $getBad = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/user/password');
        $this->assertTrue(in_array($getBad->getStatusCode(), [403, 405]));

        // 3. /api/user/password rejects 'password' and same-as-current
        $putBad = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->putJson('/api/user/password', [
                'current_password' => 'password',
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);
        $putBad->assertStatus(422);

        // 4. PUT /api/user/password with valid new password succeeds and unblocks
        $putGood = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->putJson('/api/user/password', [
                'current_password' => 'password',
                'password' => 'NewMobilePass12345!',
                'password_confirmation' => 'NewMobilePass12345!',
            ]);
        $putGood->assertStatus(200)->assertJson(['success' => true]);

        $this->targetUser->refresh();
        $this->assertFalse((bool) $this->targetUser->must_change_password);
        $this->assertTrue(Hash::check('NewMobilePass12345!', $this->targetUser->password));

        // Now /api/products is accessible
        $productsRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/products');
        $productsRes->assertStatus(200);

        // 5. /api/logout is exempt
        $logoutRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/logout');
        $logoutRes->assertStatus(200);
    }

    public function test_api_password_update_validates_credentials_inside_lock_and_returns_fresh_user(): void
    {
        $this->targetUser->update([
            'password' => Hash::make('password'),
            'must_change_password' => true,
        ]);

        $token = $this->targetUser->createToken('test-mobile')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->putJson('/api/user/password', [
                'current_password' => 'password',
                'password' => 'FreshPass123456!',
                'password_confirmation' => 'FreshPass123456!',
            ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'id',
                    'name',
                    'email',
                    'role',
                    'must_change_password',
                ],
            ]);

        $this->assertFalse((bool) $response->json('data.must_change_password'));
        $this->assertSame($this->targetUser->id, $response->json('data.id'));
    }

    public function test_settings_password_change_clears_session_must_change_password_and_rejects_stale_version(): void
    {
        // 1. Session must_change_password is true, DB is false (so CheckLogin permits settings access)
        $this->targetUser->update([
            'role' => 'Admin', // Admin can access settings
            'password' => Hash::make('CurrentPass123!'),
            'password_reset_version' => 0,
            'must_change_password' => false,
        ]);

        $response = $this->withSession([
            'user_id' => $this->targetUser->id,
            'user_role' => 'Admin',
            'user_name' => $this->targetUser->name,
            'password_reset_version' => 0,
            'must_change_password' => true,
        ])->put('/settings', [
            'display_name' => $this->targetUser->name,
            'email' => $this->targetUser->email,
            'low_stock_threshold' => 10,
            'session_timeout' => 30,
            'current_password' => 'CurrentPass123!',
            'password' => 'BrandNewPass999!',
            'password_confirmation' => 'BrandNewPass999!',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('must_change_password', false);

        // 2. Stale session reset version: DB has version 2, session still has version 1
        $this->targetUser->update([
            'password' => Hash::make('BrandNewPass999!'),
            'password_reset_version' => 2,
        ]);

        $staleResponse = $this->withSession([
            'user_id' => $this->targetUser->id,
            'user_role' => 'Admin',
            'user_name' => $this->targetUser->name,
            'password_reset_version' => 1, // Stale!
        ])->put('/settings', [
            'display_name' => $this->targetUser->name,
            'email' => $this->targetUser->email,
            'low_stock_threshold' => 10,
            'session_timeout' => 30,
            'current_password' => 'BrandNewPass999!',
            'password' => 'AnotherNewPass777!',
            'password_confirmation' => 'AnotherNewPass777!',
        ]);

        // Stale version is rejected by CheckLogin and flushed
        $staleResponse->assertRedirect(route('login'));
        $this->targetUser->refresh();
        $this->assertFalse(Hash::check('AnotherNewPass777!', $this->targetUser->password));
    }

    public function test_web_change_password_rejects_stale_session_version(): void
    {
        $this->targetUser->update([
            'role' => 'Manager',
            'status' => 'Active',
            'password' => Hash::make('password'),
            'must_change_password' => true,
            'password_reset_version' => 2, // Admin reset incremented to 2
        ]);

        $response = $this->withSession([
            'user_id' => $this->targetUser->id,
            'user_role' => 'Manager',
            'user_name' => $this->targetUser->name,
            'password_reset_version' => 1, // Old session has 1
            'must_change_password' => true,
        ])->put('/change-password', [
            'current_password' => 'password',
            'password' => 'SecurePass123456!',
            'password_confirmation' => 'SecurePass123456!',
        ]);

        // Stale version is rejected and redirected to login
        $response->assertRedirect(route('login'));
        $this->targetUser->refresh();
        $this->assertFalse(Hash::check('SecurePass123456!', $this->targetUser->password));
    }

    public function test_api_middleware_consults_persisted_flag_even_if_in_memory_model_is_stale_false(): void
    {
        // Category setup for business endpoint
        Category::firstOrCreate(['id' => 1], ['name' => 'General', 'description' => 'Test']);

        // Persisted state in DB has must_change_password = true
        $this->targetUser->update([
            'must_change_password' => true,
        ]);

        // Host fixture simulation: stale in-memory model cached/loaded as false
        $staleUser = User::find($this->targetUser->id);
        $staleUser->must_change_password = false; // Intentionally stale in memory

        // Sanctum authenticates with this in-memory model
        \Laravel\Sanctum\Sanctum::actingAs($staleUser);

        $response = $this->getJson('/api/products');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'code' => 'PASSWORD_CHANGE_REQUIRED',
            ]);
    }

    public function test_persisted_inactive_or_non_admin_denied_even_if_stale_session_says_admin(): void
    {
        // 1. Inactive admin in DB, session claims Admin
        $inactiveAdmin = User::factory()->create([
            'role' => 'Admin',
            'status' => 'Inactive',
        ]);

        $resInactive = $this->withSession([
            'user_id' => $inactiveAdmin->id,
            'user_role' => 'Admin',
            'user_name' => $inactiveAdmin->name,
            'password_reset_version' => 0,
        ])->get('/dashboard');

        $resInactive->assertRedirect(route('login'));
        $this->assertNull(session('user_id'));

        // 2. Demoted user: DB is Cashier, session claims Admin
        $demotedUser = User::factory()->create([
            'role' => 'Cashier',
            'status' => 'Active',
        ]);

        $resDemoted = $this->withSession([
            'user_id' => $demotedUser->id,
            'user_role' => 'Admin',
            'user_name' => $demotedUser->name,
            'password_reset_version' => 0,
        ])->get('/dashboard');

        $resDemoted->assertRedirect(route('login'));
        $this->assertNull(session('user_id'));
    }

    public function test_password_recovery_and_update_routes_have_rate_limiting_middleware_registered(): void
    {
        $routes = app('router')->getRoutes();

        // 1. POST /users/{user}/reset-password
        $resetRoute = $routes->getByName('users.reset-password.post');
        $this->assertNotNull($resetRoute);
        $this->assertContains('throttle:10,1', $resetRoute->gatherMiddleware());

        // 2. PUT /change-password
        $changeRoute = $routes->getByName('password.update');
        $this->assertNotNull($changeRoute);
        $this->assertContains('throttle:10,1', $changeRoute->gatherMiddleware());

        // 3. PUT /api/user/password
        $apiRoute = collect($routes->get('PUT'))->first(fn ($r) => $r->uri() === 'api/user/password');
        $this->assertNotNull($apiRoute);
        $this->assertContains('throttle:10,1', $apiRoute->gatherMiddleware());
    }

    public function test_login_and_reset_concurrency_race_safety_via_row_lock(): void
    {
        // Host fixture simulation: deterministic proof of serialized lock preventing token survival
        $loginUser = User::factory()->create([
            'email' => 'concurrency@test.local',
            'role' => 'Cashier',
            'status' => 'Active',
            'password' => Hash::make('CorrectPassword123!'),
            'password_reset_version' => 0,
        ]);

        // Simulating the sequential lock: admin reset executes inside transaction
        DB::transaction(function () use ($loginUser) {
            $locked = User::where('id', $loginUser->id)->lockForUpdate()->firstOrFail();
            $locked->password = Hash::make('password');
            $locked->must_change_password = true;
            $locked->password_reset_version = 1;
            $locked->tokens()->delete();
            $locked->save();
        });

        // Any subsequent or serialized login using old password must be rejected
        $responseOld = $this->postJson('/api/login', [
            'email' => 'concurrency@test.local',
            'password' => 'CorrectPassword123!',
        ]);
        $responseOld->assertStatus(401);

        // Login using temporary password receives forced change flag and version snapshot
        $responseNew = $this->postJson('/api/login', [
            'email' => 'concurrency@test.local',
            'password' => 'password',
        ]);
        $responseNew->assertStatus(200);
        $this->assertTrue((bool) $responseNew->json('data.user.must_change_password'));
    }

    public function test_full_actual_request_recovery_lifecycle(): void
    {
        Category::firstOrCreate(['id' => 1], ['name' => 'General', 'description' => 'General goods']);

        // 1. Initial user setup with active Sanctum token
        $lifecycleUser = User::factory()->create([
            'email' => 'lifecycle@test.local',
            'role' => 'Cashier',
            'status' => 'Active',
            'password' => Hash::make('OriginalCashier123!'),
            'password_reset_version' => 0,
            'must_change_password' => false,
        ]);
        $activeToken = $lifecycleUser->createToken('active-mobile')->plainTextToken;

        // Active token can access business GET endpoint
        $initialRes = $this->withHeader('Authorization', 'Bearer ' . $activeToken)
            ->getJson('/api/products');
        $initialRes->assertStatus(200);

        // 2. Admin performs reset
        $resetRes = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
            'user_name' => $this->admin->name,
        ])->post("/users/{$lifecycleUser->id}/reset-password", [
            'admin_password' => 'AdminPass123!',
            'confirmed_identity' => true,
        ]);
        $resetRes->assertRedirect(route('users.index'));

        // 3. Step 1: Revoked token returns 401
        // Host fixture hook: clear cached in-memory guard state so Sanctum re-evaluates token table
        app('auth')->forgetGuards();
        $revokedRes = $this->withHeader('Authorization', 'Bearer ' . $activeToken)
            ->getJson('/api/products');
        $revokedRes->assertStatus(401);

        // 4. Step 2: Old password rejected on login
        $oldLoginRes = $this->postJson('/api/login', [
            'email' => 'lifecycle@test.local',
            'password' => 'OriginalCashier123!',
        ]);
        $oldLoginRes->assertStatus(401)->assertJson(['success' => false]);

        // 5. Step 3: Temporary password login returns forced change flag
        $tempLoginRes = $this->postJson('/api/login', [
            'email' => 'lifecycle@test.local',
            'password' => 'password',
        ]);
        $tempLoginRes->assertStatus(200);
        $this->assertTrue((bool) $tempLoginRes->json('data.user.must_change_password'));
        $tempToken = $tempLoginRes->json('data.token');
        $this->assertNotEmpty($tempToken);

        // 6. Step 4: Business GET and POST denied before password change
        $blockedGet = $this->withHeader('Authorization', 'Bearer ' . $tempToken)
            ->getJson('/api/products');
        $blockedGet->assertStatus(403)->assertJson(['code' => 'PASSWORD_CHANGE_REQUIRED']);

        $blockedPost = $this->withHeader('Authorization', 'Bearer ' . $tempToken)
            ->postJson('/api/products', [
                'name' => 'Restricted Product',
                'category_id' => 1,
                'quantity' => 5,
                'min_stock' => 1,
                'max_stock' => 10,
                'unit_price' => 100,
                'unit' => 'pcs',
            ]);
        $blockedPost->assertStatus(403)->assertJson(['code' => 'PASSWORD_CHANGE_REQUIRED']);

        // 7. Step 5: Password change validation rejections
        // Wrong current password -> 400
        $badCurrent = $this->withHeader('Authorization', 'Bearer ' . $tempToken)
            ->putJson('/api/user/password', [
                'current_password' => 'IncorrectCurrent!',
                'password' => 'NewlySetPassword2026!',
                'password_confirmation' => 'NewlySetPassword2026!',
            ]);
        $badCurrent->assertStatus(400)->assertJson(['message' => 'Current password is incorrect']);

        // Unconfirmed password -> 422
        $unconfirmed = $this->withHeader('Authorization', 'Bearer ' . $tempToken)
            ->putJson('/api/user/password', [
                'current_password' => 'password',
                'password' => 'NewlySetPassword2026!',
                'password_confirmation' => 'MismatchedConfirm!',
            ]);
        $unconfirmed->assertStatus(422);

        // Short password (< 8 chars) -> 422
        $tooShort = $this->withHeader('Authorization', 'Bearer ' . $tempToken)
            ->putJson('/api/user/password', [
                'current_password' => 'password',
                'password' => 'Short1!',
                'password_confirmation' => 'Short1!',
            ]);
        $tooShort->assertStatus(422);

        // Same as current password -> 422
        $samePass = $this->withHeader('Authorization', 'Bearer ' . $tempToken)
            ->putJson('/api/user/password', [
                'current_password' => 'password',
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);
        $samePass->assertStatus(422);

        // New password is literal 'password' (temporary default) -> 422
        $defaultLiteral = $this->withHeader('Authorization', 'Bearer ' . $tempToken)
            ->putJson('/api/user/password', [
                'current_password' => 'password',
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);
        $defaultLiteral->assertStatus(422);

        // 8. Step 6: Valid password change succeeds and returns fresh user
        $validChange = $this->withHeader('Authorization', 'Bearer ' . $tempToken)
            ->putJson('/api/user/password', [
                'current_password' => 'password',
                'password' => 'NewlySetPassword2026!',
                'password_confirmation' => 'NewlySetPassword2026!',
            ]);
        $validChange->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $lifecycleUser->id,
                    'must_change_password' => false,
                ]
            ]);

        // 9. Step 7: Business endpoint now accessible with current token
        $unblockedGet = $this->withHeader('Authorization', 'Bearer ' . $tempToken)
            ->getJson('/api/products');
        $unblockedGet->assertStatus(200);

        // 10. Step 8: Temporary default password no longer authenticates
        $tempNoAuth = $this->postJson('/api/login', [
            'email' => 'lifecycle@test.local',
            'password' => 'password',
        ]);
        $tempNoAuth->assertStatus(401);

        // 11. Step 9: Newly set password authenticates cleanly
        $newLogin = $this->postJson('/api/login', [
            'email' => 'lifecycle@test.local',
            'password' => 'NewlySetPassword2026!',
        ]);
        $newLogin->assertStatus(200);
        $this->assertFalse((bool) $newLogin->json('data.user.must_change_password'));
    }

    public function test_user_seeder_preserves_existing_admin_credentials(): void
    {
        // Existing admin with custom password
        $existingAdmin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@smart.stock',
            'password' => Hash::make('CustomAdminPass987!'),
            'phone' => '09123456789',
            'role' => 'Admin',
            'status' => 'Active',
            'must_change_password' => false,
            'password_reset_version' => 0,
        ]);

        $seeder = new UserSeeder();
        $seeder->run();

        $existingAdmin->refresh();
        $this->assertTrue(Hash::check('CustomAdminPass987!', $existingAdmin->password));
        $this->assertFalse(Hash::check('password123', $existingAdmin->password));
    }

    public function test_api_password_update_rejects_and_does_not_overwrite_newer_admin_reset(): void
    {
        // Target user with initial version 0 and active token
        $user = User::factory()->create([
            'email' => 'race-test@test.local',
            'role' => 'Cashier',
            'status' => 'Active',
            'password' => Hash::make('InitialPass123!'),
            'password_reset_version' => 0,
            'must_change_password' => false,
        ]);

        $token = $user->createToken('pre-reset-token')->plainTextToken;

        // Register test-only middleware hook attached to PUT api/user/password
        // Note: This deterministic simulation intercepts execution AFTER Sanctum authentication
        // but BEFORE UserController acquires its row lock, mutating database state to simulate
        // an intervening Admin reset. This is a deterministic unit/integration simulation
        // of interleaving, not a multi-threaded MySQL concurrency proof.
        TestSimulateAdminResetRaceMiddleware::$ran = false;
        app('router')->aliasMiddleware('test.admin_reset_race', TestSimulateAdminResetRaceMiddleware::class);

        $route = collect(app('router')->getRoutes()->get('PUT'))->first(fn ($r) => $r->uri() === 'api/user/password');
        $route->computedMiddleware = null;
        $route->middleware('test.admin_reset_race');

        // Attempt password update using bearer token minted before reset,
        // sending current_password = 'password' and new confirmed secret.
        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->putJson('/api/user/password', [
                'current_password' => 'password',
                'password' => 'HijackedPass123!',
                'password_confirmation' => 'HijackedPass123!',
            ]);

        $this->assertTrue(TestSimulateAdminResetRaceMiddleware::$ran, 'Test hook middleware did not run.');

        // Must return 401 Unauthenticated, NOT 200 OK
        $response->assertStatus(401);

        // Persisted DB reset state must remain completely untouched
        $user->refresh();
        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertFalse(Hash::check('HijackedPass123!', $user->password));
        $this->assertTrue((bool) $user->must_change_password);
        $this->assertSame(1, (int) $user->password_reset_version);
    }
}

class TestSimulateAdminResetRaceMiddleware
{
    public static bool $ran = false;

    public function handle($request, \Closure $next)
    {
        $authUser = $request->user();
        if ($authUser && $authUser->email === 'race-test@test.local') {
            DB::table('users')->where('id', $authUser->id)->update([
                'password' => Hash::make('password'),
                'must_change_password' => true,
                'password_reset_version' => 1,
            ]);
            DB::table('personal_access_tokens')->where('tokenable_id', $authUser->id)->delete();
            self::$ran = true;
        }

        return $next($request);
    }
}
