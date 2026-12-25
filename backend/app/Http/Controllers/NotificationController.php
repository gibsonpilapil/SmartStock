<?php

namespace App\Http\Controllers;

use App\Helpers\NotificationHelper;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index()
    {
        $notifications = NotificationHelper::getNotifications();
        
        return response()->json([
            'success' => true,
            'count' => count($notifications),
            'notifications' => $notifications
        ]);
    }

    public function count(Request $request)
    {
        $lastRead = $request->get('last_read', session('notifications_last_read'));
        $count = NotificationHelper::getUnreadCount($lastRead);
        
        return response()->json([
            'success' => true,
            'count' => $count
        ]);
    }

    public function markAllAsRead(Request $request)
    {
        session(['notifications_last_read' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'Notifications marked as read'
        ]);
    }

    public function markAsRead(Request $request, string $notification)
    {
        // The notifications dropdown calls POST /notifications/{id}/read,
        // which never existed — every click 404'd. Notifications are
        // computed low-stock alerts with synthetic ids (low_stock_<id>);
        // there is no notifications table, so per-item read state lives
        // in the session, same as markAllAsRead's last_read timestamp.
        $readIds = session('notifications_read_ids', []);
        $readIds[$notification] = now()->toISOString();
        session(['notifications_read_ids' => $readIds]);

        return response()->json([
            'success' => true,
            'message' => 'Notification marked as read'
        ]);
    }
}