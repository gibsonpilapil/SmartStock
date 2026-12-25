<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Models\User;
use Inertia\Inertia;

class LoginController extends Controller
{
    public function showLogin()
    {
        // Remove the session check - just show login page
        return Inertia::render('Auth/Login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        // Brute-force protection: at most 5 failed attempts per email+IP
        // per minute. The API login and the password-change endpoints
        // already carry throttle middleware; the web login had none.
        $throttleKey = Str::lower($request->input('email')) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $throttleKey) {
            $user = User::where('email', $request->email)->lockForUpdate()->first();

            if ($user && Hash::check($request->password, $user->password)) {
                // Check if user is active
                if ($user->status !== 'Active') {
                    return back()->withErrors(['email' => 'Your account is inactive. Please contact administrator.']);
                }

                // Restrict web console access to Admin and Manager only
                if (!in_array($user->role, ['Admin', 'Manager'])) {
                    return back()->withErrors([
                        'email' => 'Access denied. Only Admin and Manager accounts can access the Web Management Portal. Cashier, Staff, and Member users must use the Mobile App.'
                    ])->withInput();
                }

                RateLimiter::clear($throttleKey);

                // Regenerate the session ID on authentication: the pre-login
                // (anonymous) session must not become the authenticated one
                // (session fixation). regenerate() migrates existing data.
                session()->regenerate();

                // Store user ID in session
                session()->put('user_id', $user->id);
                session()->put('user_name', $user->name);
                session()->put('user_role', $user->role);
                session()->put('password_reset_version', (int) ($user->password_reset_version ?? 0));
                session()->put('must_change_password', (bool) $user->must_change_password);

                if ($user->must_change_password) {
                    return redirect()->route('password.change');
                }

                return redirect()->route('dashboard')->with('success', 'Welcome back, ' . $user->name . '!');
            }

            RateLimiter::hit($throttleKey, 60);

            return back()->withErrors(['email' => 'Invalid credentials.'])->withInput();
        });
    }

    public function logout()
    {
        // invalidate() flushes the data AND issues a fresh session ID —
        // flush() alone kept the authenticated session's ID alive.
        session()->invalidate();
        session()->regenerateToken();
        return redirect()->route('login')->with('success', 'You have been logged out successfully.');
    }

    public function showForgotPassword()
    {
        return Inertia::render('Auth/ForgotPassword');
    }
}