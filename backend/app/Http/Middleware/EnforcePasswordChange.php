<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforcePasswordChange
{
    /**
     * Handle an incoming request.
     * Blocks users with must_change_password = true from business endpoints.
     * Strictly exempts ONLY:
     * - GET api/me
     * - POST api/logout
     * - PUT api/user/password
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            // Unconditionally consult persisted database state so stale in-memory models cannot bypass
            $mustChange = (bool) \App\Models\User::where('id', $user->id)->value('must_change_password');
            $user->must_change_password = $mustChange;

            if ($mustChange) {
                $path = trim($request->path(), '/');
                $method = strtoupper($request->method());

                $isExempt = ($method === 'GET' && $path === 'api/me')
                    || ($method === 'POST' && $path === 'api/logout')
                    || ($method === 'PUT' && $path === 'api/user/password');

                if (!$isExempt) {
                    return response()->json([
                        'success' => false,
                        'code' => 'PASSWORD_CHANGE_REQUIRED',
                        'message' => 'Password change required before accessing this resource.',
                    ], 403);
                }
            }
        }

        return $next($request);
    }
}
