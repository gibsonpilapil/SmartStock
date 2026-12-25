<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $user->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully',
            'data' => $user
        ]);
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();
        // ponytail: In-memory snapshot version check protects against intervening reset overwrites; upgrade to distributed atomic locks if multi-region active-active.
        $authVersion = $user ? (int) ($user->password_reset_version ?? 0) : null;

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

        return \Illuminate\Support\Facades\DB::transaction(function () use ($user, $validated, $authVersion) {
            $locked = \App\Models\User::where('id', $user->id)->lockForUpdate()->firstOrFail();

            if ($authVersion !== null && (int) ($locked->password_reset_version ?? 0) !== $authVersion) {
                return response()->json([
                    'message' => 'Unauthenticated.'
                ], 401);
            }

            if (!Hash::check($validated['current_password'], $locked->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Current password is incorrect'
                ], 400);
            }

            if (Hash::check($validated['password'], $locked->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'The new password must be different from your current password.'
                ], 422);
            }

            $locked->update([
                'password' => Hash::make($validated['password']),
                'must_change_password' => false,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Password updated successfully',
                'data' => $locked->fresh(),
            ]);
        });
    }
}