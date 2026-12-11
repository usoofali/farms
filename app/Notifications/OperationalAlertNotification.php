<?php

namespace App\Notifications;

use App\Models\Alert;
use App\Models\User;
use App\Services\Notifications\NotificationChannelResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OperationalAlertNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Alert $alert,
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
        $farmName = $this->alert->farm->name ?? 'All Farms';
        $severity = $this->alert->severity->label();

        return (new MailMessage)
            ->subject("[Anka Farms - {$severity}] {$this->alert->title}")
            ->greeting('Hello,')
            ->line("Farm: {$farmName}")
            ->line("Alert Type: {$this->alert->alert_type->label()}")
            ->line($this->alert->message)
            ->action('Open Alerts & Weather', url('/alerts'))
            ->line('Thank you, Anka Integrated Farms PFIMS.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'alert_id' => $this->alert->id,
            'farm_id' => $this->alert->farm_id,
            'farm_name' => $this->alert->farm->name ?? 'All Farms',
            'category' => $this->alert->alert_type->label(),
            'alert_type' => $this->alert->alert_type->value,
            'severity' => $this->alert->severity->value,
            'title' => $this->alert->title,
            'message' => $this->alert->message,
            'action_url' => '/alerts',
            'action_label' => 'View Alerts',
        ];
    }
}
