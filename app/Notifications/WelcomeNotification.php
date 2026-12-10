<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WelcomeNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $companyName,
        public string $subdomain,
        public string $adminName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = "https://{$this->subdomain}.widelyhr.com";

        return (new MailMessage)
            ->subject("Welcome to WidelyHR, {$this->adminName}!")
            ->greeting("Hello {$this->adminName}!")
            ->line("Your WidelyHR account for **{$this->companyName}** is being set up.")
            ->line("Once ready, you'll access your portal at:")
            ->action("{$this->subdomain}.widelyhr.com", $url)
            ->line("We'll send you another email when your account is active.")
            ->line('In the meantime, you can:')
            ->line('- Prepare your employee list for import')
            ->line('- Gather your company policies (attendance, leave, payroll)')
            ->line('- Download the Clock App for your employees from My Portal')
            ->salutation('Welcome aboard,<br>The WidelyHR Team');
    }
}
