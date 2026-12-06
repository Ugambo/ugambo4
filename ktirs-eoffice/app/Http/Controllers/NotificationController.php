<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('notifications.index', [
            'notifications' => $request->user()->notifications()->paginate(30),
        ]);
    }

    /** Marks one notification read and opens what it is about. */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $data = $notification->data;
        if (! empty($data['document_id'])) {
            return redirect()->route('documents.show', $data['document_id']);
        }
        // HR notices name an internal route (never a raw URL)
        if (! empty($data['route']) && Route::has($data['route'])) {
            try {
                return redirect()->route($data['route'], $data['params'] ?? []);
            } catch (\Throwable) {
                // the record it pointed to is gone; fall through
            }
        }

        return redirect()->route('inbox.index');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back()->with('status', 'All notifications marked as read.');
    }
}
