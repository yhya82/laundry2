<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Support\NotificationPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    /**
     * Your notification history, newest first, filtered by the tiles:
     * Unread (default), All, or one kind. Only ever your own -- the bell
     * only shows unread ones.
     */
    public function index(Request $request): View
    {
        $mine = fn (): Builder => Notification::where('user_id', auth()->id());

        // The kind lives in the title, so count by title once.
        $titles = $mine()->selectRaw('title, count(*) as n')->groupBy('title')->pluck('n', 'title');
        $kindCounts = array_fill_keys(array_keys(NotificationPresenter::KINDS), 0);
        $kindTitles = array_fill_keys(array_keys(NotificationPresenter::KINDS), []);
        foreach ($titles as $title => $n) {
            $kind = NotificationPresenter::kind((string) $title);
            $kindCounts[$kind] += (int) $n;
            $kindTitles[$kind][] = (string) $title;
        }

        $unreadCount = $mine()->where('is_read', false)->count();
        $tileCounts = ['unread' => $unreadCount, 'all' => (int) $titles->sum()] + $kindCounts;

        $tile = $request->query('tile', 'unread');
        $tile = array_key_exists($tile, $tileCounts) ? $tile : 'unread';

        $query = $mine();
        match ($tile) {
            'unread' => $query->where('is_read', false),
            'all' => null,
            default => $query->whereIn('title', $kindTitles[$tile] ?: ['']),
        };

        $notifications = $query->latest()->latest('id')->paginate(20)->withQueryString();
        $details = NotificationPresenter::details($notifications->getCollection(), $request->user());

        return view('notifications.index', compact('notifications', 'unreadCount', 'tile', 'tileCounts', 'details'));
    }

    public function markRead(Notification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === auth()->id(), 403);

        $notification->update(['is_read' => true]);

        return back();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        Notification::where('user_id', auth()->id())
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return back();
    }
}
