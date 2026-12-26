<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Welcome email sent when an account is provisioned.
 *
 * Two flavours:
 *   - Self-service trial: the user chose their own password, so we just
 *     point them at the login page.
 *   - Admin-provisioned (demo → signup conversion): the password was
 *     auto-generated, so we send a secure "set your password" link instead
 *     of a plaintext password (industry best practice for accounts created
 *     on the user's behalf).
 */
class WelcomeNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $companyName,
        public string $subdomain,
        public string $adminName,
        public bool $adminProvisioned = false,
        public ?string $setPasswordUrl = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $domain = config('tenancy.app_domain', 'widelyhr.com');
        $portalHost = "{$this->subdomain}.{$domain}";
        $portalUrl = "https://{$portalHost}";

        // Admin-provisioned (converted from a demo request): no password was
        // chosen by the user, so invite them to set one via a secure link.
        if ($this->adminProvisioned && $this->setPasswordUrl) {
            return (new MailMessage)
                ->subject('Welcome to WidelyHR — set your password')
                ->greeting("Hello {$this->adminName}!")
                ->line("Your WidelyHR account for **{$this->companyName}** has been created by our team.")
                ->line('To get started, set your password using the button below:')
                ->action('Set Your Password', $this->setPasswordUrl)
                ->line("Once set, you'll access your portal at {$portalHost}.")
                ->line("On your first login we'll guide you through a short setup — company profile, structure, and inviting your team.")
                ->line('This link expires in 60 minutes. If it has expired, use "Forgot password" on the login page.')
                ->salutation('Welcome aboard,<br>The WidelyHR Team');
        }

        // Self-service trial: the user already chose their own password.
        return (new MailMessage)
            ->subject("Welcome to WidelyHR, {$this->adminName}!")
            ->greeting("Hello {$this->adminName}!")
            ->line("Your WidelyHR account for **{$this->companyName}** is ready.")
            ->line('Log in with the email address and password you chose:')
            ->action($portalHost, $portalUrl)
            ->line("On your first login we'll guide you through a short setup — company profile, structure, and inviting your team.")
            ->line('In the meantime, you can:')
            ->line('- Prepare your employee list for import')
            ->line('- Gather your company policies (attendance, leave, payroll)')
            ->line('- Download the Clock App for your employees from My Portal')
            ->salutation('Welcome aboard,<br>The WidelyHR Team');
    }
}
