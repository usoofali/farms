<?php

namespace App\Http\Middleware;

use App\Models\Farm;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $activeFarmId = $request->hasSession() ? $request->session()->get('active_farm_id') : null;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'currency' => [
                'code' => config('farms.currency', 'NGN'),
                'symbol' => config('farms.currency_symbol', '₦'),
            ],
            'auth' => [
                'user' => $user,
                'roles' => $user !== null ? $user->getRoleNames()->values()->all() : [],
                'permissions' => $user !== null ? $user->getAllPermissions()->pluck('name')->values()->all() : [],
                'farms' => $user !== null
                    ? Farm::query()
                        ->accessibleTo($user)
                        ->orderBy('name')
                        ->get(['id', 'code', 'name'])
                    : [],
                'hasAllFarmsAccess' => $user !== null ? $user->hasAllFarmsAccess() : false,
            ],
            'activeFarmId' => $activeFarmId !== null ? (int) $activeFarmId : null,
            'notifications' => $user instanceof User ? [
                'unread_count' => $user->unreadNotifications()->count(),
                'recent' => $user->notifications()
                    ->latest()
                    ->limit(6)
                    ->get()
                    ->map(static function (DatabaseNotification $item): array {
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
                            'is_read' => $item->read_at !== null,
                            'created_at_human' => $item->created_at?->diffForHumans() ?? 'Just now',
                        ];
                    })
                    ->values()
                    ->all(),
            ] : [
                'unread_count' => 0,
                'recent' => [],
            ],
            'flash' => [
                'success' => $request->hasSession() ? $request->session()->get('success') : null,
                'error' => $request->hasSession() ? $request->session()->get('error') : null,
                'warning' => $request->hasSession() ? $request->session()->get('warning') : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
