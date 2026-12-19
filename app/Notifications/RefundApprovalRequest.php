<?php

namespace App\Notifications;

use App\Models\Refund;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RefundApprovalRequest extends Notification
{
    use Queueable;

    public function __construct(public Refund $refund) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $amount = number_format($this->refund->amount, 2);
        $threshold = number_format(config('tenancy.refund_approval_threshold', 100000), 2);

        return (new MailMessage)
            ->subject("Refund Approval Required — ₦{$amount}")
            ->greeting('Refund Approval Required')
            ->line("A refund of **₦{$amount}** requires your approval (above ₦{$threshold} threshold).")
            ->line("Reason: {$this->refund->reason}")
            ->line("Requested by: " . ($this->refund->requester?->name ?? 'Unknown'))
            ->action('Review Refund', url('/system/refunds'))
            ->line('This refund will be processed via Paystack upon approval.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Refund Approval Required',
            'body' => "A refund of ₦" . number_format($this->refund->amount, 2) . " requires your approval.",
            'action_url' => url('/system/refunds'),
            'refund_id' => $this->refund->id,
        ];
    }
}
