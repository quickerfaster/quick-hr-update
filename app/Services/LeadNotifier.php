<?php

namespace App\Services;

use App\Models\SignupRequest;
use App\Models\User;
use App\Notifications\LeadNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Notifies internal recipients about new leads (trial signups / demo requests).
 *
 * Recipients come from config (see config/tenancy.php):
 *   - tenancy.lead_notification_roles  → users holding those roles
 *   - tenancy.lead_notification_emails → extra raw addresses (Sales/Marketing
 *                                        distribution lists), notified on demand
 *
 * Failures are logged, never thrown, so lead capture is never blocked by a
 * notification/delivery problem.
 */
class LeadNotifier
{
    /**
     * Send the lead notification for a new signup/demo request.
     */
    public function notify(SignupRequest $signup): void
    {
        try {
            $notification = new LeadNotification($signup);

            // Role-based recipients (existing user accounts)
            $roles = array_filter((array) config('tenancy.lead_notification_roles', []));
            if ($roles) {
                // Platform staff live in the CENTRAL database — query there
                // explicitly so a lead submitted on a tenant subdomain still
                // notifies the right people.
                foreach (User::on('central')->role($roles)->get() as $user) {
                    $user->notify($notification);
                }
            }

            // Raw email recipients (on-demand, no account required)
            $emails = array_filter((array) config('tenancy.lead_notification_emails', []));
            if ($emails) {
                Notification::route('mail', $emails)->notify($notification);
            }
        } catch (\Throwable $e) {
            Log::warning('Lead notification failed', [
                'signup_id' => $signup->id,
                'source' => $signup->source,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
