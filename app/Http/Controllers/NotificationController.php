<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filter = (string) $request->string('filter', 'all');
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $query = $user->notifications()->latest();
        if ($filter === 'unread') {
            $query->whereNull('read_at');
        }

        $notifications = $query
            ->paginate($perPage)
            ->withQueryString()
            ->through(static function (DatabaseNotification $item): array {
                /** @var array<string, mixed> $data */
                $data = $item->data;

                return [
                    'id' => $item->id,
                    'category' => (string) ($data['category'] ?? 'System Update'),
                    'severity' => (string) ($data['severity'] ?? 'info'),
                    'title' => (string) ($data['title'] ?? 'Notification'),
                    'message' => (string) ($data['message'] ?? ''),
                    'farm_name' => isset($data['farm_name']) ? (string) $data['farm_name'] : null,
                    'action_url' => (string) ($data['action_url'] ?? '/dashboard'),
                    'action_label' => (string) ($data['action_label'] ?? 'Open'),
                    'is_read' => $item->read_at !== null,
                    'read_at' => $item->read_at?->toDateTimeString(),
                    'created_at_human' => $item->created_at?->diffForHumans() ?? 'Just now',
                ];
            });

        return Inertia::render('notifications/Index', [
            'notificationsList' => $notifications,
            'filters' => [
                'filter' => $filter === 'unread' ? 'unread' : 'all',
                'per_page' => $perPage,
            ],
            'summary' => [
                'unread_count' => $user->unreadNotifications()->count(),
                'total_count' => $user->notifications()->count(),
            ],
        ]);
    }

    public function markRead(Request $request, string $notificationId): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var DatabaseNotification|null $notification */
        $notification = $user->notifications()->whereKey($notificationId)->first();
        if ($notification !== null && $notification->read_at === null) {
            $notification->markAsRead();
        }

        return redirect()->back();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->back()->with('success', 'All notifications marked as read.');
    }
}
