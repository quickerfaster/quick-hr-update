<?php

namespace App\Http\Livewire;

use App\Models\SignupRequest;
use App\Notifications\DemoRequestNotification;
use App\Models\User;
use Livewire\Component;

/**
 * Demo request form for mid-market / enterprise prospects.
 *
 * Simpler than the full SignupWizard — no plan selection, no password.
 * Stores as a signup_request with source='demo' and notifies super admins.
 */
class DemoRequestForm extends Component
{
    public string $companyName = '';
    public string $contactName = '';
    public string $email = '';
    public string $phone = '';
    public string $employeeCount = '';
    public string $notes = '';

    public bool $submitted = false;

    protected function rules(): array
    {
        return [
            'companyName' => 'required|string|min:2|max:100',
            'contactName' => 'required|string|min:2|max:100',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:20',
            'employeeCount' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:500',
        ];
    }

    public function render()
    {
        return view('livewire.demo-request-form');
    }

    public function submit(): void
    {
        $this->validate();

        // Store as a signup_request with source=demo.
        // No plan, no subdomain, no password — this is a contact request.
        SignupRequest::create([
            'company_name' => $this->companyName,
            'subdomain' => 'demo-' . \Illuminate\Support\Str::random(8),
            'company_email' => $this->email,
            'company_phone' => $this->phone,
            'employee_count' => $this->employeeCount,
            'admin_name' => $this->contactName,
            'admin_email' => $this->email,
            'admin_password' => bcrypt(\Illuminate\Support\Str::random(32)),
            'status' => 'pending',
            'source' => SignupRequest::SOURCE_DEMO,
            'notes' => $this->notes,
        ]);

        // Notify all super admins about the demo request.
        // Wrapped in try/catch so a notification/delivery failure can never
        // orphan the signup_request created above or 500 the form.
        try {
            $notifyRoles = config('tenancy.demo_notification_roles', ['super_admin', 'platform_admin']);
            $recipients = User::role($notifyRoles)->get();

            foreach ($recipients as $admin) {
                $admin->notify(new DemoRequestNotification(
                    $this->companyName,
                    $this->contactName,
                    $this->email,
                    $this->phone,
                    $this->employeeCount,
                ));
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Demo request notification failed', [
                'company' => $this->companyName,
                'error' => $e->getMessage(),
            ]);
        }

        $this->submitted = true;
    }
}
