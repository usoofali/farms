<?php

namespace App\Services\Notifications;

use App\Models\User;

class NotificationChannelResolver
{
    /**
     * Resolve enabled delivery channels for a user.
     * Kept focused on in-app database + email now, with one clean hook for future channels (e.g. WhatsApp).
     *
     * @return list<string>
     */
    public function channelsFor(User $user, bool $includeEmail = true): array
    {
        $channels = ['database'];

        if ($includeEmail && ! empty($user->email)) {
            $channels[] = 'mail';
        }

        return $channels;
    }
}
