<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        // Check if user is Admin or Manager
        if (!in_array(session('user_role'), ['Admin', 'Manager'])) {
            return redirect()->route('dashboard')->withErrors(['error' => 'Access denied. Admin/Manager only.']);
        }

        return $next($request);
    }
}