<?php

namespace App\Http\Controllers;

use App\Models\NotificationModel;
use Illuminate\Http\Request;

class WebNotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $tab = (string) $request->query('tab', 'all');
        if (! in_array($tab, ['all', 'unread', 'read'], true)) {
            $tab = 'all';
        }

        $type = trim((string) $request->query('type', ''));
        $search = trim((string) $request->query('search', ''));

        $baseQuery = NotificationModel::query()->where('user_id', $user->id);

        $kpi = [
            'total'  => (clone $baseQuery)->count(),
            'unread' => (clone $baseQuery)->whereNull('read_at')->count(),
            'read'   => (clone $baseQuery)->whereNotNull('read_at')->count(),
            'today'  => (clone $baseQuery)->whereDate('created_at', now('Asia/Manila')->toDateString())->count(),
        ];

        $tabCounts = [
            'all'    => $kpi['total'],
            'unread' => $kpi['unread'],
            'read'   => $kpi['read'],
        ];

        $types = (clone $baseQuery)
            ->select('type')
            ->distinct()
            ->orderBy('type')
            ->pluck('type')
            ->filter()
            ->values()
            ->all();

        $query = clone $baseQuery;

        if ($tab === 'unread') {
            $query->whereNull('read_at');
        } elseif ($tab === 'read') {
            $query->whereNotNull('read_at');
        }

        if ($type !== '') {
            $query->where('type', $type);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('message', 'like', "%{$search}%")
                  ->orWhere('type', 'like', "%{$search}%");
            });
        }

        $notifications = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(8)
            ->withQueryString();

        return view('notifications.index', compact(
            'notifications',
            'kpi',
            'tab',
            'tabCounts',
            'type',
            'types',
            'search'
        ));
    }

    public function markRead(Request $request, NotificationModel $notification)
    {
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 403);

        $notification->markAsRead();

        if ($request->boolean('redirect')) {
            $url = $notification->actionUrl($request->user());
            if ($url) {
                return redirect()->to($url);
            }
        }

        return back()->with('success', 'Notification marked as read.');
    }

    public function markAllRead(Request $request)
    {
        $updated = NotificationModel::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('success', $updated > 0
            ? "Marked {$updated} notification(s) as read."
            : 'All notifications are already read.');
    }

    public function destroy(Request $request, NotificationModel $notification)
    {
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 403);

        $notification->delete();

        return back()->with('success', 'Notification removed.');
    }
}
