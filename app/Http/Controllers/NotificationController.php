<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * B-08 in-app notifications, shared by routes/admin/notifications.php and
 * routes/buyer/notifications.php. A user only ever reaches their own rows
 * (another user's id is a 404).
 */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('notifications.index', [
            'notifications' => $user->notifications()->paginate(20),
            'unread' => $user->unreadNotifications()->count(),
            'area' => $user->isAdmin() ? 'admin' : 'buyer',
        ]);
    }

    /** Mark one as read and open what it is about. */
    public function read(Request $request, string $notification): RedirectResponse
    {
        $user = $request->user();
        $row = $user->notifications()->whereKey($notification)->firstOrFail();
        $row->markAsRead();

        $route = $row->data['route'] ?? null;
        $area = $user->isAdmin() ? 'admin.' : 'buyer.';

        if (is_string($route) && str_starts_with($route, $area) && Route::has($route) && isset($row->data['order_id'])) {
            return redirect()->route($route, $row->data['order_id']);
        }

        return redirect()->route($area.'notifications.index');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }
}
