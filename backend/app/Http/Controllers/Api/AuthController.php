<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
            $user = User::where('email', $request->email)->lockForUpdate()->first();

            if (!$user || !Hash::check($request->password, $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid credentials'
                ], 401);
            }

            if ($user->status !== 'Active') {
                return response()->json([
                    'success' => false,
                    'message' => 'Your account is inactive'
                ], 403);
            }

            // Role-based mobile access (client spec):
            // Only Manager, Cashier, Staff, and Member are allowed on mobile.
            // Admin accounts must manage the system via the Web Admin console.
            $allowedMobileRoles = ['Manager', 'Cashier', 'Staff', 'Member'];
            if (!in_array($user->role, $allowedMobileRoles)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Admin accounts cannot log in on mobile. Please use the Web Admin portal.'
                ], 403);
            }

            // Create token inside lock
            $token = $user->createToken('inventory-api')->plainTextToken;

            return response()->json([
                'success' => true,
                'message' => 'Login successful',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'store_name' => $user->getStoreName(),
                        'email' => $user->email,
                        'role' => $user->role,
                        'phone' => $user->phone,
                        'must_change_password' => (bool) $user->must_change_password,
                    ],
                    'token' => $token,
                    'token_type' => 'Bearer'
                ]
            ]);
        });
    }

    public function register(Request $request)
    {
        // Public registration disabled.
        // Members must be created by Manager/Admin in the Web Portal,
        // and staff accounts are pre-provisioned.
        return response()->json([
            'success' => false,
            'message' => 'Public account registration is disabled. Please contact your store manager.'
        ], 403);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully'
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        if ($user) {
            $user->store_name = $user->getStoreName();
        }

        return response()->json([
            'success' => true,
            'data' => $user
        ]);
    }
}