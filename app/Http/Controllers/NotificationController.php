<?php

namespace App\Http\Controllers;

use App\Services\InAppNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notifications, for every role: the signed-in person's own notifications, newest first,
 * 15 per page (All, Unread or Archived). Opening one marks it read and goes to its page;
 * archiving hides it from the list without deleting it.
 */
class NotificationController extends Controller
{
    public function __construct(private readonly InAppNotifications $notifications) {}

    public function index(Request $request): Response
    {
        $filter = in_array($request->query('filter'), InAppNotifications::FILTERS, true) ? $request->query('filter') : 'all';
        $page = $this->notifications->page($request->user(), $filter, max(1, (int) $request->query('page', 1)));

        return Inertia::render('shared/notifications', [
            'filter' => $filter,
            'notifications' => [
                'rows' => $page->items(),
                'page' => $page->currentPage(),
                'pageSize' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $url = $this->notifications->open($request->user(), $notification);

        return $url ? redirect($url) : back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->notifications->markAllRead($request->user());

        return back();
    }

    public function archive(Request $request, string $notification): RedirectResponse
    {
        $this->notifications->archive($request->user(), $notification);

        return back();
    }

    public function archiveRead(Request $request): RedirectResponse
    {
        $this->notifications->archiveAllRead($request->user());

        return back();
    }
}
