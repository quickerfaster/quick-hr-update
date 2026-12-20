<?php

namespace App\Notifications;

use App\Models\SignupRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notifies internal recipients (super admins, platform staff, Sales,
 * Marketing, …) about a new lead — a free-trial signup or a demo request.
 *
 * Mail only. The library owns the `notifications` table for its own
 * NotificationService, so app notifications must not use Laravel's
 * built-in `database` channel (it would force a UUID id into a bigint
 * column).
 */
class LeadNotification extends Notification
{
    use Queueable;

    public function __construct(public SignupRequest $signup) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $isDemo = $this->signup->isDemo();
        $kind = $isDemo ? 'Demo Request' : 'Free Trial Signup';
        $intro = $isDemo
            ? "has requested a product demo."
            : "has started a free trial.";

        $mail = (new MailMessage)
            ->subject("{$kind}: {$this->signup->company_name}")
            ->greeting("New {$kind}")
            ->line("**{$this->signup->admin_name}** from **{$this->signup->company_name}** {$intro}")
            ->line("Email: {$this->signup->admin_email}")
            ->when($this->signup->company_phone, fn ($m) => $m->line("Phone: {$this->signup->company_phone}"))
            ->when($this->signup->employee_count, fn ($m) => $m->line("Team size: **{$this->signup->employee_count}**"));

        if (!$isDemo && $this->signup->plan) {
            $mail->line("Plan: {$this->signup->plan->name}");
        }

        return $mail
            ->action('View in Admin', url('/system/signup-requests?source=' . $this->signup->source))
            ->line('Follow up within 24 hours.');
    }
}
