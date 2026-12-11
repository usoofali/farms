<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerBookingNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $subjectLine,
        public readonly string $customerName,
        public readonly string $headline,
        public readonly string $bodyLine,
        public readonly ?string $extraLine = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("[Anka Integrated Farms] {$this->subjectLine}")
            ->greeting("Hello {$this->customerName},")
            ->line($this->headline)
            ->line($this->bodyLine);

        if ($this->extraLine !== null && $this->extraLine !== '') {
            $mail->line($this->extraLine);
        }

        return $mail->line('Thank you for buying quality eggs from Anka Integrated Farms Limited.');
    }
}
