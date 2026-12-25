<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'id' => $request->session()->get('user_id'),
                'user' => $request->session()->get('user_name'),
                'role' => $request->session()->get('user_role'),
                'avatar' => $request->session()->get('user_avatar'),
                'must_change_password' => (bool) $request->session()->get('must_change_password', false),
                'notifications_count' => fn () => $request->session()->has('user_id')
                    ? \App\Helpers\NotificationHelper::getUnreadCount()
                    : 0,
                'notifications_latest_at' => fn () => $request->session()->has('user_id')
                    ? \App\Helpers\NotificationHelper::getLatestNotificationTime()
                    : null,
            ],
            // Controllers also flash 'error' (e.g. ->with('error', ...)) and
            // 'info' — previously only 'success' was shared, so every error
            // flash was written to the session and silently never shown.
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
            ],
            'errors' => fn () => $request->session()->get('errors')
                ? $request->session()->get('errors')->getBag('default')->getMessages()
                : (object) [],
            'links' => fn () => [],
        ];
    }
}
