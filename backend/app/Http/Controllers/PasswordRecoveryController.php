<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogger;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PasswordRecoveryController extends Controller
{
    /**
     * Show Admin confirmation form to reset a user's password.
     */
    public function confirmReset(Request $request, User $user)
    {
        $admin = $this->getPersistedAdmin();
        if (!$admin) {
            return redirect()->route('dashboard')->withErrors(['error' => 'Access denied. Active Administrator privileges required.']);
        }

        if ($admin->id === $user->id) {
            return redirect()->route('users.index')->withErrors(['error' => 'You cannot reset your own password via admin recovery. Use Settings to change your password.']);
        }

        return Inertia::render('Users/ResetPassword', [
            'targetUser' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'status' => $user->status,
            ],
        ]);
    }

    /**
     * Execute Admin password reset for a target user.
     */
    public function reset(Request $request, User $user)
    {
        $admin = $this->getPersistedAdmin();
        if (!$admin) {
            return redirect()->route('dashboard')->withErrors(['error' => 'Access denied. Active Administrator privileges required.']);
        }

        if ($admin->id === $user->id) {
            return redirect()->route('users.index')->withErrors(['error' => 'You cannot reset your own password via admin recovery. Use Settings to change your password.']);
        }

        $request->validate([
            'admin_password' => 'required|string',
            'confirmed_identity' => 'required|accepted',
        ], [
            'admin_password.required' => 'Your administrator password is required to authorize this reset.',
            'confirmed_identity.accepted' => 'You must verify and confirm the user identity before proceeding.',
        ]);

        if (!Hash::check($request->admin_password, $admin->password)) {
            return back()->withErrors(['admin_password' => 'Administrator password confirmation failed.']);
        }

        DB::transaction(function () use ($user, $admin) {
            $target = User::where('id', $user->id)->lockForUpdate()->firstOrFail();

            $target->password = Hash::make('password');
            $target->must_change_password = true;
            $target->password_reset_version = ((int) ($target->password_reset_version ?? 0)) + 1;
            $target->save();

            // Revoke active Sanctum API tokens for target user
            $target->tokens()->delete();

            // Audit log without disclosing passwords or secrets
            ActivityLogger::log(
                'reset_password',
                'User',
                $target->id,
                "Admin '{$admin->name}' (ID: {$admin->id}) reset password for user '{$target->name}' (ID: {$target->id}) to temporary default",
                [
                    'admin_id' => $admin->id,
                    'target_user_id' => $target->id,
                ],
                $admin->id
            );
        });

        return redirect()->route('users.index')->with(
            'success',
            "Password for {$user->name} has been reset to temporary default 'password'. The user must change it upon their next login."
        );
    }

    /**
     * Show forced password change form for authenticated web users.
     */
    public function showChangePassword(Request $request)
    {
        $userId = session('user_id');
        if (!$userId) {
            return redirect()->route('login');
        }

        $user = User::find($userId);
        if (!$user) {
            session()->flush();
            return redirect()->route('login');
        }

        if (!$user->must_change_password) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/ChangePassword', [
            'user' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ],
        ]);
    }

    /**
     * Process forced password change for authenticated web users.
     */
    public function updatePassword(Request $request)
    {
        $userId = session('user_id');
        if (!$userId) {
            return redirect()->route('login');
        }

        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
                function ($attribute, $value, $fail) use ($request) {
                    if (strtolower(trim($value)) === 'password') {
                        $fail('The new password cannot be the temporary default password.');
                    }
                    if ($value === $request->current_password) {
                        $fail('The new password must be different from your current password.');
                    }
                },
            ],
        ]);

        DB::transaction(function () use ($userId, $validated) {
            $user = User::where('id', $userId)->lockForUpdate()->firstOrFail();

            // Prevent stale writes bypassing newer reset
            $sessionVersion = (int) session('password_reset_version', 0);
            if ((int) ($user->password_reset_version ?? 0) !== $sessionVersion) {
                throw ValidationException::withMessages([
                    'current_password' => ['Your session has expired because your password was reset. Please log in again.'],
                ]);
            }

            if (!Hash::check($validated['current_password'], $user->password)) {
                throw ValidationException::withMessages([
                    'current_password' => ['Current password is incorrect.'],
                ]);
            }

            if (Hash::check($validated['password'], $user->password)) {
                throw ValidationException::withMessages([
                    'password' => ['The new password must be different from your current password.'],
                ]);
            }

            $user->password = Hash::make($validated['password']);
            $user->must_change_password = false;
            $user->save();
        });

        // Rotate the session ID after a credential change, same as at login.
        session()->regenerate();
        session(['must_change_password' => false]);

        return redirect()->route('dashboard')->with('success', 'Password changed successfully. You can now use all system features.');
    }

    /**
     * Resolve the persisted active Admin from session.
     */
    private function getPersistedAdmin(): ?User
    {
        $adminId = session('user_id');
        if (!$adminId) {
            return null;
        }

        $admin = User::find($adminId);
        if (!$admin || $admin->role !== 'Admin' || $admin->status !== 'Active') {
            return null;
        }

        return $admin;
    }
}
