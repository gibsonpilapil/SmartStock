<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;

class ErrorHandler
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        try {
            $response = $next($request);

            // Log successful requests for debugging
            if (config('app.debug')) {
                Log::info('Request processed successfully', [
                    'url' => $request->fullUrl(),
                    'method' => $request->method(),
                    'user_id' => Auth::id(),
                    'ip' => $request->ip(),
                    'status' => $response->getStatusCode()
                ]);
            }

            return $response;
        } catch (\Exception $e) {
            // Log the error
            Log::error('Request failed', [
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'user_id' => Auth::id(),
                'ip' => $request->ip(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Handle different types of exceptions
            if ($e instanceof \Illuminate\Validation\ValidationException) {
                return $this->handleValidationException($e, $request);
            }

            if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                return $this->handleModelNotFoundException($e, $request);
            }

            if ($e instanceof \Illuminate\Auth\AuthenticationException) {
                return $this->handleAuthenticationException($e, $request);
            }

            // Handle other exceptions
            return $this->handleGeneralException($e, $request);
        }
    }

    /**
     * Handle validation exceptions
     */
    protected function handleValidationException(\Illuminate\Validation\ValidationException $e, Request $request)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        }

        return redirect()
            ->back()
            ->withInput($request->input())
            ->withErrors($e->errors())
            ->with('error', 'Please correct the errors below.');
    }

    /**
     * Handle model not found exceptions
     */
    protected function handleModelNotFoundException(\Illuminate\Database\Eloquent\ModelNotFoundException $e, Request $request)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => 'Resource not found',
                'error' => class_basename($e->getModel()) . ' not found'
            ], 404);
        }

        return back()->with('error', 'The requested resource was not found.');
    }

    /**
     * Handle authentication exceptions
     */
    protected function handleAuthenticationException(\Illuminate\Auth\AuthenticationException $e, Request $request)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated'
            ], 401);
        }

        return redirect()->route('login')->with('error', 'Please log in to continue.');
    }

    /**
     * Handle general exceptions
     */
    protected function handleGeneralException(\Exception $e, Request $request)
    {
        // In production, don't expose detailed error messages
        $message = config('app.debug') ? $e->getMessage() : 'Something went wrong. Please try again later.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'error_code' => 'INTERNAL_ERROR'
            ], 500);
        }

        return back()->with('error', $message);
    }
}
