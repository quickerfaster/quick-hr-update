<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DemoRequestNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $companyName,
        public string $contactName,
        public string $email,
        public string $phone,
        public string $employeeCount,
    ) {}

    public function via(object $notifiable): array
    {
        // Mail only. The library owns the `notifications` table (bigint id +
        // channel/subject/body) for its own NotificationService; Laravel's
        // built-in `database` channel forces a UUID id and would fail there.
        // In-app delivery is handled by the library's notification engine.
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Demo Request: {$this->companyName}")
            ->greeting('New Demo Request')
            ->line("**{$this->contactName}** from **{$this->companyName}** has requested a product demo.")
            ->when($this->employeeCount, fn ($m) => $m->line("Team size: **{$this->employeeCount}** employees"))
            ->line("Email: {$this->email}")
            ->when($this->phone, fn ($m) => $m->line("Phone: {$this->phone}"))
            ->action('View in Admin', url('/system/signup-requests?source=demo'))
            ->line('Follow up within 24 hours to schedule the demo call.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => "Demo Request: {$this->companyName}",
            'body' => "{$this->contactName} ({$this->email}) from {$this->companyName} requested a demo.",
            'action_url' => url('/system/signup-requests?source=demo'),
            'company_name' => $this->companyName,
            'contact_name' => $this->contactName,
            'email' => $this->email,
        ];
    }
}
