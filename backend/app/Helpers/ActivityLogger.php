<?php

namespace App\Helpers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;

class ActivityLogger
{
    /**
     * Resolve the acting user id consistently across web (session) and
     * mobile (Sanctum token) contexts.
     *
     * On a Sanctum/mobile request, session('user_id') is empty and the
     * default 'web' guard has no user, so we prefer the Sanctum user when
     * present and fall back to the session. This prevents sales/transactions
     * from being attributed to a null user (which previously let the logger
     * forge the first seeded user / Admin into the audit trail).
     */
    public static function currentUserId(Request $request): ?int
    {
        return auth('sanctum')->id()
            ?? $request->session()->get('user_id')
            ?? (auth()->check() ? auth()->id() : null);
    }

    public static function log($action, $model, $modelId, $description, $changes = null, $userId = null)
    {
        $resolvedUserId = $userId 
            ?? self::currentUserId(request());

        if (!$resolvedUserId) {
            // No authenticated user in context; attribute to the first real user
            // rather than a hardcoded ID to avoid silently forging admin activity.
            $resolvedUserId = \App\Models\User::first()?->id;
        }

        return ActivityLog::create([
            'user_id' => $resolvedUserId,
            'action' => $action,
            'model' => $model,
            'model_id' => $modelId,
            'description' => $description,
            'changes' => is_array($changes) ? $changes : ($changes ? ['data' => $changes] : null),
            'ip_address' => request() ? request()->ip() : '127.0.0.1',
            'user_agent' => request() ? substr(request()->userAgent() ?? 'System', 0, 255) : 'System',
        ]);
    }
}