<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emails a prospect the shared demo environment's access details.
 *
 * Sent manually by Sales/platform staff via the "Send Demo Access" action on
 * a demo request — deliberately NOT on the public form (the demo login is
 * shared, so it must not be handed out to every form submitter).
 *
 * Mail only (see LeadNotification::via() for why Laravel's database channel
 * can't be used against the library's notifications table).
 */
class DemoAccessNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $companyName,
        public string $contactName,
        public string $demoUrl,
        public string $demoEmail,
        public string $demoPassword,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your WidelyHR demo access')
            ->greeting("Hello {$this->contactName}!")
            ->line("Here are the access details for your WidelyHR demo for **{$this->companyName}**.")
            ->line("**Demo URL:** {$this->demoUrl}")
            ->line("**Email:** {$this->demoEmail}")
            ->line("**Password:** {$this->demoPassword}")
            ->action('Open the Demo', $this->demoUrl)
            ->line('This is a shared sandbox, so please feel free to explore — we will walk you through it together on our call.')
            ->salutation('The WidelyHR Team');
    }
}
