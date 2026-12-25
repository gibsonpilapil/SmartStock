<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Member;
use App\Models\PushToken;
use App\Helpers\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * PR G — settings persistence & full-reset integrity.
 *
 * Preferences were written to the session only and evaporated at logout;
 * they now persist on the user row (users.preferences JSON). The full
 * reset wiped the points ledger, activity log and push registry with no
 * backup at all, and its *_backup_* tables accumulated forever — both
 * fixed. The dead Settings import stub (route + controller + button,
 * flashing a message the middleware never shared) is removed.
 */
class SettingsAndResetIntegrityTest extends TestCase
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

    private function webAs(User $user)
    {
        return $this->withSession([
            'user_id' => $user->id,
            'user_role' => $user->role,
            'user_name' => $user->name,
        ]);
    }

    private function settingsPayload(array $overrides = []): array
    {
        return array_merge([
            'display_name' => $this->manager->name,
            'email' => $this->manager->email,
            'low_stock_threshold' => 25,
            'email_low_stock' => true,
            'email_daily_report' => true,
            'email_transaction_alerts' => false,
            'session_timeout' => 45,
            'require_2fa' => true,
            'email_login_notifications' => false,
        ], $overrides);
    }

    private function tableNames(): array
    {
        return collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'table'"))
            ->pluck('name')->all();
    }

    // ---------- Preferences persistence ----------

    public function test_settings_update_persists_preferences_to_the_user_row(): void
    {
        $response = $this->webAs($this->manager)->put('/settings', $this->settingsPayload());
        $response->assertRedirect();

        $prefs = $this->manager->refresh()->preferences;
        $this->assertNotNull($prefs, 'Preferences must be stored on the user row, not only in the session');
        $this->assertEquals(25, $prefs['low_stock_threshold']);
        $this->assertEquals(45, $prefs['session_timeout']);
        $this->assertTrue($prefs['email_daily_report']);
        $this->assertTrue($prefs['require_2fa']);
        $this->assertFalse($prefs['email_transaction_alerts']);

        // And a fresh page load reads them back from the row.
        $page = $this->webAs($this->manager)->get('/settings');
        $page->assertInertia(fn (Assert $p) => $p
            ->where('settings.low_stock_threshold', 25)
            ->where('settings.session_timeout', 45)
            ->where('settings.email_daily_report', true)
        );
    }

    public function test_settings_index_falls_back_to_defaults_when_nothing_saved(): void
    {
        $page = $this->webAs($this->manager)->get('/settings');
        $page->assertInertia(fn (Assert $p) => $p
            ->where('settings.low_stock_threshold', 10)
            ->where('settings.session_timeout', 30)
            ->where('settings.theme', 'light')
        );
    }

    public function test_settings_reset_restores_defaults_in_the_database(): void
    {
        $this->webAs($this->manager)->put('/settings', $this->settingsPayload());
        $this->assertEquals(25, $this->manager->refresh()->preferences['low_stock_threshold']);

        $this->webAs($this->manager)->get('/settings/reset');

        $prefs = $this->manager->refresh()->preferences;
        $this->assertEquals(10, $prefs['low_stock_threshold']);
        $this->assertEquals(30, $prefs['session_timeout']);
    }

    public function test_settings_export_reads_the_persisted_preferences_not_the_session(): void
    {
        $this->webAs($this->manager)->put('/settings', $this->settingsPayload(['low_stock_threshold' => 33]));

        // Poison the legacy session copy: the export must ignore it.
        $response = $this->withSession([
            'user_id' => $this->manager->id,
            'user_role' => 'Manager',
            'user_settings' => ['low_stock_threshold' => 999],
        ])->get('/settings/export');

        $response->assertStatus(200);
        $data = json_decode($response->getContent(), true);
        $this->assertEquals(33, $data['low_stock_threshold']);
    }

    // ---------- Full reset backups + pruning ----------

    public function test_full_reset_backs_up_points_activity_and_push_tables(): void
    {
        $member = Member::create([
            'name' => 'Points Member',
            'status' => 'Active',
            'created_by' => $this->manager->id,
            'points_balance' => 10,
            'credit_balance' => 0,
            'total_points_earned' => 10,
        ]);
        DB::table('member_point_transactions')->insert([
            'member_id' => $member->id,
            'type' => 'earn',
            'points' => 10,
            'value' => 0,
            'reference' => 'POS-TEST-1',
            'notes' => 'seed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        PushToken::create(['user_id' => $this->manager->id, 'token' => 'device-token-1', 'is_active' => true]);
        ActivityLogger::log('test_seed', 'Product', 1, 'seeded activity entry', null, $this->admin->id);

        $response = $this->webAs($this->admin)->post('/settings/full-reset', ['confirm' => 'RESET']);
        $response->assertRedirect();
        $response->assertSessionHas('success');

        // Live tables wiped (activity log holds only the reset's own entry).
        $this->assertEquals(0, DB::table('member_point_transactions')->count());
        $this->assertEquals(0, DB::table('push_tokens')->count());
        $this->assertEquals(1, DB::table('activity_logs')->count());

        // …but this time there ARE backups of all three.
        $tables = $this->tableNames();
        $pointsBackup = collect($tables)->first(fn ($t) => str_starts_with($t, 'member_point_transactions_backup_'));
        $pushBackup = collect($tables)->first(fn ($t) => str_starts_with($t, 'push_tokens_backup_'));
        $activityBackup = collect($tables)->first(fn ($t) => str_starts_with($t, 'activity_logs_backup_'));
        $this->assertNotNull($pointsBackup, 'Points ledger must be backed up before the wipe');
        $this->assertNotNull($pushBackup, 'Push device registry must be backed up before the wipe');
        $this->assertNotNull($activityBackup, 'Activity log must be backed up before the wipe');
        $this->assertEquals(1, DB::table($pointsBackup)->count());
        $this->assertEquals(1, DB::table($pushBackup)->count());
        $this->assertGreaterThanOrEqual(1, DB::table($activityBackup)->count());
    }

    public function test_full_reset_prunes_old_backup_sets_keeping_the_newest_three(): void
    {
        foreach (['20260101_000000', '20260202_000000', '20260303_000000', '20260404_000000'] as $suffix) {
            foreach (['products', 'users'] as $base) {
                Schema::create("{$base}_backup_{$suffix}", function (Blueprint $table) {
                    $table->id();
                });
            }
        }

        $response = $this->webAs($this->admin)->post('/settings/full-reset', ['confirm' => 'RESET']);
        $response->assertSessionHas('success');

        // Newest three sets survive: today's reset + the two newest fakes.
        $this->assertTrue(Schema::hasTable('products_backup_20260404_000000'));
        $this->assertTrue(Schema::hasTable('products_backup_20260303_000000'));
        // The two oldest sets are gone.
        $this->assertFalse(Schema::hasTable('products_backup_20260202_000000'));
        $this->assertFalse(Schema::hasTable('users_backup_20260101_000000'));
    }

    // ---------- Import stub removal ----------

    public function test_settings_import_endpoint_no_longer_exists(): void
    {
        $response = $this->webAs($this->manager)->get('/settings/import');
        $response->assertStatus(404);
    }
}
