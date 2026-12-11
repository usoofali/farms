<?php

namespace App\Notifications;

use App\Models\User;
use App\Services\Notifications\NotificationChannelResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SystemEventNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $category,
        public readonly string $title,
        public readonly string $message,
        public readonly string $actionUrl = '/dashboard',
        public readonly string $actionLabel = 'Open PFIMS',
        public readonly ?string $farmName = null,
        public readonly string $severity = 'info',
        private readonly bool $includeEmail = true,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return ['database'];
        }

        return app(NotificationChannelResolver::class)->channelsFor($notifiable, $this->includeEmail);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $farmLabel = $this->farmName ?? 'All Farms';

        return (new MailMessage)
            ->subject("[Anka Farms] {$this->title}")
            ->greeting('Hello,')
            ->line("Farm: {$farmLabel}")
            ->line("Update: {$this->category}")
            ->line($this->message)
            ->action($this->actionLabel, url($this->actionUrl))
            ->line('Thank you, Anka Integrated Farms PFIMS.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'category' => $this->category,
            'severity' => $this->severity,
            'title' => $this->title,
            'message' => $this->message,
            'farm_name' => $this->farmName,
            'action_url' => $this->actionUrl,
            'action_label' => $this->actionLabel,
        ];
    }
}
