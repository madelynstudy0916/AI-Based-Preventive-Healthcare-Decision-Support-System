<?php

namespace App\Http\Controllers;

use App\Models\InAppNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = $request->user()
            ->inAppNotifications()
            ->latest()
            ->paginate(20);

        return view('notifications.index', [
            'notifications' => $notifications,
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
