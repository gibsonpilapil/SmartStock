<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

/**
 * PR D — login hardening.
 *
 * The web login had no brute-force protection at all (the API login and
 * the password-change endpoints already carry throttle middleware) and
 * never rotated the session ID: the anonymous pre-login session simply
 * became the authenticated one (session fixation), and password changes
 * kept the same session alive.
 */
class LoginHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->create([
            'role' => 'Manager',
            'status' => 'Active',
            'email' => 'manager@smartstock.test',
            'password' => bcrypt('password123'),
            'must_change_password' => false,
        ]);
    }

    public function test_successful_login_regenerates_the_session_id(): void
    {
        $this->get('/login');
        $before = session()->getId();
        $this->assertNotEmpty($before);

        $response = $this->post('/login', [
            'email' => 'manager@smartstock.test',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertEquals($this->manager->id, session('user_id'));
        $this->assertNotEquals($before, session()->getId(), 'Session ID must rotate on authentication');
    }

    public function test_login_is_throttled_after_five_failed_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => 'manager@smartstock.test',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        // The 6th attempt is refused by the limiter — even with the
        // CORRECT password — and the account is not signed in.
        $blocked = $this->post('/login', [
            'email' => 'manager@smartstock.test',
            'password' => 'password123',
        ]);
        $blocked->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('email'));
        $this->assertNull(session('user_id'));
    }

    public function test_a_few_failures_do_not_lock_out_a_valid_login(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->post('/login', [
                'email' => 'manager@smartstock.test',
                'password' => 'wrong-password',
            ]);
        }

        $response = $this->post('/login', [
            'email' => 'manager@smartstock.test',
            'password' => 'password123',
        ]);
        $response->assertRedirect(route('dashboard'));
        $this->assertEquals($this->manager->id, session('user_id'));
    }

    public function test_wrong_password_gets_the_normal_error_below_the_threshold(): void
    {
        $response = $this->post('/login', [
            'email' => 'manager@smartstock.test',
            'password' => 'wrong-password',
        ]);
        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Invalid credentials', session('errors')->first('email'));
    }

    public function test_password_change_regenerates_the_session_id(): void
    {
        $this->post('/login', [
            'email' => 'manager@smartstock.test',
            'password' => 'password123',
        ]);
        $before = session()->getId();

        $response = $this->put('/change-password', [
            'current_password' => 'password123',
            'password' => 'newpassword456',
            'password_confirmation' => 'newpassword456',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertNotEquals($before, session()->getId(), 'Session ID must rotate after a credential change');
        $this->assertTrue(Hash::check('newpassword456', $this->manager->refresh()->password));
    }

    public function test_logout_invalidates_the_session(): void
    {
        $this->post('/login', [
            'email' => 'manager@smartstock.test',
            'password' => 'password123',
        ]);
        $before = session()->getId();
        $this->assertEquals($this->manager->id, session('user_id'));

        $response = $this->post('/logout');
        $response->assertRedirect(route('login'));
        $this->assertNull(session('user_id'));
        $this->assertNotEquals($before, session()->getId());
    }
}
