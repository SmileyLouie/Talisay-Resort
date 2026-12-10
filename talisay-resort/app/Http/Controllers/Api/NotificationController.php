<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NotificationModel;
use App\Services\GuestNotificationService;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        if ($user && $user->isTourist()) {
            app(GuestNotificationService::class)->syncForUser($user);
        }

        $notifications = NotificationModel::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json($notifications);
    }

    /**
     * Lightweight feed for live badge/list updates (admin + guest bells).
     */
    public function pulse(Request $request)
    {
        $user = $request->user();
        if ($user && $user->isTourist()) {
            app(GuestNotificationService::class)->syncForUser($user);
        }

        $items = NotificationModel::where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn (NotificationModel $n) => $n->toBellItem($user))
            ->values();

        return response()->json([
            'unread' => $user->unreadNotificationCount(),
            'latest_id' => (int) ($items->first()['id'] ?? 0),
            'items' => $items,
            'stamps' => \App\Support\Realtime::stamps(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function markRead($id)
    {
        $notification = NotificationModel::where('user_id', auth()->id())->findOrFail($id);
        $notification->markAsRead();

        return response()->json(['message' => 'Notification marked as read.']);
    }

    public function markAllRead()
    {
        NotificationModel::where('user_id', auth()->id())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'All notifications marked as read.']);
    }
}
