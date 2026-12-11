<?php

namespace App\Services\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Throwable;

class FarmNotificationService
{
    /**
     * Send an in-app and email notification to active users holding the given permission and farm scope.
     */
    public function notifyFarmUsers(
        ?int $farmId,
        string $permission,
        Notification $notification,
        ?int $excludeUserId = null,
    ): int {
        try {
            $recipients = User::query()
                ->where('is_active', true)
                ->when($excludeUserId !== null, static fn ($q) => $q->where('id', '!=', $excludeUserId))
                ->get()
                ->filter(static function (User $user) use ($farmId, $permission): bool {
                    if (! $user->can($permission)) {
                        return false;
                    }

                    return $farmId === null || $user->canAccessFarm($farmId);
                });

            if ($recipients->isEmpty()) {
                return 0;
            }

            NotificationFacade::send($recipients, $notification);

            return $recipients->count();
        } catch (Throwable $e) {
            Log::warning('Failed dispatching farm user notification.', [
                'permission' => $permission,
                'farm_id' => $farmId,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /**
     * Send an in-app and email notification to a specific user.
     */
    public function notifyUser(?User $user, Notification $notification): void
    {
        if ($user === null || ! $user->is_active) {
            return;
        }

        try {
            $user->notify($notification);
        } catch (Throwable $e) {
            Log::warning('Failed dispatching user notification.', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Send an email notification to a customer email address when available.
     */
    public function notifyCustomerEmail(?string $email, Notification $notification): void
    {
        if ($email === null || trim($email) === '') {
            return;
        }

        try {
            NotificationFacade::route('mail', trim($email))->notify($notification);
        } catch (Throwable $e) {
            Log::warning('Failed dispatching customer email notification.', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
