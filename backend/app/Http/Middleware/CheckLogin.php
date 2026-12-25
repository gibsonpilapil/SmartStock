<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckLogin
{
    public function handle(Request $request, Closure $next): Response
    {
        // Check if user is logged in
        if (!session()->has('user_id')) {
            return redirect()->route('login')->withErrors(['error' => 'Please login to continue.']);
        }

        // Check session timeout
        $userSettings = session('user_settings', []);
        $timeoutMinutes = $userSettings['session_timeout'] ?? 30;
        
        $lastActivity = session('last_activity');
        $now = time();
        
        if ($lastActivity) {
            $inactiveSeconds = $now - $lastActivity;
            $timeoutSeconds = $timeoutMinutes * 60;
            
            if ($inactiveSeconds > $timeoutSeconds) {
                // Session expired - logout user
                session()->flush();
                return redirect()->route('login')
                    ->withErrors(['error' => 'Your session has expired due to inactivity. Please login again.']);
            }
        }

        $isPosRoute = $request->is('pos*') || ($request->route() && str_starts_with($request->route()->getName() ?? '', 'pos.'));
        $allowedRoles = $isPosRoute ? ['Admin', 'Manager', 'Cashier', 'Staff'] : ['Admin', 'Manager'];

        // Check persisted user status and role every request
        $user = \App\Models\User::find(session('user_id'));
        if (!$user || $user->status !== 'Active' || !in_array($user->role, $allowedRoles)) {
            session()->flush();
            return redirect()->route('login')
                ->withErrors(['error' => 'Your account is inactive or unauthorized.']);
        }

        // Validate session password reset version (legacy sessions without key treated as 0)
        $sessionVersion = (int) session('password_reset_version', 0);
        $userVersion = (int) ($user->password_reset_version ?? 0);
        if ($sessionVersion !== $userVersion) {
            session()->flush();
            return redirect()->route('login')
                ->withErrors(['error' => 'Your session has expired because your password was reset. Please log in with your new credentials.']);
        }

        // Enforce web role restriction on existing sessions (POS routes allow Cashier and Staff)
        $isPosRoute = $request->is('pos*') || ($request->route() && str_starts_with($request->route()->getName() ?? '', 'pos.'));
        $allowedRoles = $isPosRoute ? ['Admin', 'Manager', 'Cashier', 'Staff'] : ['Admin', 'Manager'];

        if (!in_array(session('user_role'), $allowedRoles)) {
            session()->flush();
            return redirect()->route('login')
                ->withErrors(['error' => 'Access denied. Only Admin and Manager accounts can access the Web Portal.']);
        }
        
        // Update last activity time
        session(['last_activity' => $now]);

        // Forced password change flow on web
        if ($user->must_change_password) {
            $currentRoute = $request->route() ? $request->route()->getName() : null;
            $currentPath = trim($request->path(), '/');

            $allowedPaths = ['change-password', 'logout'];
            $isAllowed = in_array($currentPath, $allowedPaths) || in_array($currentRoute, ['password.change', 'password.update', 'logout']);

            if (!$isAllowed) {
                return redirect()->route('password.change');
            }
        }

        return $next($request);
    }
}