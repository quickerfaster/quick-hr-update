<?php

namespace App\Http\Controllers;

use App\Models\SignupRequest;
use App\Notifications\DemoAccessNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Sends the shared demo environment's access details to a prospect.
 *
 * Triggered by Sales/platform staff from a demo request ("Send Demo Access").
 * Kept off the public form so the shared demo login isn't handed to every
 * submitter. Gated by the `manage_signup_requests` permission at the route.
 */
class DemoAccessController
{
    public function send(Request $request, int $id)
    {
        $signup = SignupRequest::findOrFail($id);

        if (!$signup->isDemo()) {
            return redirect()->back()->with('error',
                'Demo access can only be sent for demo requests.');
        }

        // Once converted, the client has their own account — the shared demo
        // sandbox login is no longer relevant.
        if ($signup->isConverted()) {
            return redirect()->back()->with('error',
                'This demo request has already been converted — the client has their own account.');
        }

        try {
            Notification::route('mail', $signup->admin_email)->notify(
                new DemoAccessNotification(
                    $signup->company_name,
                    $signup->admin_name,
                    $this->demoUrl(),
                    config('tenancy.demo_access_email', 'demo@widelyhr.com'),
                    config('tenancy.demo_access_password', 'demo123'),
                )
            );
        } catch (\Throwable $e) {
            Log::warning('Demo access email failed', [
                'signup_id' => $signup->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()->back()->with('error',
                'Could not send the demo access email. Please check the mail configuration.');
        }

        return redirect()->back()->with('success',
            "Demo access sent to {$signup->admin_email}.");
    }

    /**
     * The shared demo URL — config override, else https://{demo_subdomain}.{app_domain}.
     */
    protected function demoUrl(): string
    {
        if ($url = config('tenancy.demo_access_url')) {
            return rtrim($url, '/');
        }

        $subdomain = config('tenancy.demo_subdomain', 'demo');
        $domain = config('tenancy.app_domain', 'widelyhr.com');

        return "https://{$subdomain}.{$domain}";
    }
}
