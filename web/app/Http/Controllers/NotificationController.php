<?php

namespace App\Http\Controllers;

use App\Models\InAppNotification;
use App\Support\DisplayTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->string('filter')->toString();
        $filter = in_array($filter, ['all', 'unread', 'read', 'today'], true) ? $filter : 'all';
        $userNotifications = $request->user()->inAppNotifications();
        $todayStart = DisplayTime::localDayStartUtc(DisplayTime::local(now())->format('Y-m-d'));
        $todayEnd = DisplayTime::localDayEndExclusiveUtc(DisplayTime::local(now())->format('Y-m-d'));
        $todayQuery = (clone $userNotifications)
            ->where('created_at', '>=', $todayStart)
            ->where('created_at', '<', $todayEnd)
            ->latest();
        $totalCount = (clone $userNotifications)->count();
        $readCount = (clone $userNotifications)->whereNotNull('read_at')->count();
        $todayCount = (clone $todayQuery)->count();
        $featuredTodayQuery = clone $todayQuery;

        $filteredQuery = clone $userNotifications;

        if ($filter === 'unread') {
            $filteredQuery->whereNull('read_at');
            $featuredTodayQuery->whereNull('read_at');
        } elseif ($filter === 'read') {
            $filteredQuery->whereNotNull('read_at');
            $featuredTodayQuery->whereNotNull('read_at');
        } elseif ($filter === 'today') {
            $filteredQuery
                ->where('created_at', '>=', $todayStart)
                ->where('created_at', '<', $todayEnd);
        }

        $notifications = $filteredQuery->latest()->paginate(20)->withQueryString();

        return view('notifications.index', [
            'notifications' => $notifications,
            'todayNotifications' => $featuredTodayQuery->get(),
            'filter' => $filter,
            'totalCount' => $totalCount,
            'readCount' => $readCount,
            'todayCount' => $todayCount,
            'unreadCount' => $request->user()->inAppNotifications()->whereNull('read_at')->count(),
        ]);
    }

    public function markAsRead(Request $request, InAppNotification $notification): RedirectResponse
    {
        $ownedNotification = $request->user()
            ->inAppNotifications()
            ->whereKey($notification->id)
            ->firstOrFail();

        $ownedNotification->update(['read_at' => $ownedNotification->read_at ?? now()]);

        return redirect()
            ->route('notifications.index')
            ->with('status', 'The notification has been marked as read.');
    }
}
