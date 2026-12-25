<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushToken;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PushTokenController extends Controller
{
    /**
     * Store (or reactivate) a push notification token for the authenticated user.
     * Deduplicates by token: if the token exists but for another user, it is reassigned.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'token'      => 'required|string',
            'device_type'=> 'nullable|in:android,ios',
            'device_name'=> 'nullable|string|max:255',
        ]);

        $user = $request->user();

        // If token exists for another user, reassign it
        $token = PushToken::where('token', $validated['token'])->first();

        if ($token && $token->user_id !== $user->id) {
            $token->update([
                'user_id'    => $user->id,
                'device_type'=> $validated['device_type'] ?? $token->device_type,
                'device_name'=> $validated['device_name'] ?? $token->device_name,
                'is_active'  => true,
            ]);
        } else {
            PushToken::updateOrCreate(
                ['token' => $validated['token']],
                [
                    'user_id'    => $user->id,
                    'device_type'=> $validated['device_type'] ?? null,
                    'device_name'=> $validated['device_name'] ?? null,
                    'is_active'  => true,
                ]
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Push token saved',
        ]);
    }
}
