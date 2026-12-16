<?php

namespace App\Http\Controllers;

use App\Services\Notifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function __construct(private readonly Notifications $notifications) {}

    public function index(Request $request): View
    {
        $all = $this->notifications->for($request->user());
        $type = array_key_exists($request->input('type'), Notifications::TYPES) ? $request->input('type') : null;

        return view('notifications.index', [
            'items' => \App\Support\Pagination::collection($type ? $all->where('type', $type)->values() : $all),
            'counts' => $all->countBy('type'),
            'type' => $type,
            'unread' => $all->where('read', false)->count(),
        ]);
    }

    /** Mark one as read and go to what it is about. */
    public function open(Request $request, string $key): RedirectResponse
    {
        $item = $this->notifications->for($request->user())->firstWhere('key', $key);
        if (! $item) {
            return redirect()->route('notifications.index')->with('success', 'That notification no longer applies.');
        }
        $this->notifications->markRead($request->user(), [$key]);

        return redirect($item['url']);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->notifications->markRead($request->user(), $this->notifications->for($request->user())->pluck('key'));

        return back()->with('success', 'All notifications marked as read.');
    }
}
