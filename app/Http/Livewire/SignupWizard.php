<?php

namespace App\Http\Livewire;

use App\Models\Plan;
use Livewire\Component;

/**
 * Multi-step signup wizard for new clients.
 *
 * Step 1: Choose a plan (with 14-day free trial)
 * Step 2: Company details
 * Step 3: Admin account
 * Step 4: Review & submit
 */
class SignupWizard extends Component
{
    public int $step = 1;
    public ?int $planId = null;
    public int $trialDays = 14;

    // Company
    public string $companyName = '';
    public string $subdomain = '';
    public string $companyEmail = '';
    public string $companyPhone = '';

    // Admin
    public string $adminName = '';
    public string $adminEmail = '';
    public string $adminPassword = '';
    public string $adminPasswordConfirmation = '';

    public function render()
    {
        $plans = Plan::active()->ordered()->get();
        $selectedPlan = $this->planId ? Plan::find($this->planId) : null;

        return view('livewire.signup-wizard', [
            'plans' => $plans,
            'selectedPlan' => $selectedPlan,
        ]);
    }

    public function selectPlan(int $planId): void
    {
        $this->planId = $planId;
        $this->step = 2;
    }

    /**
     * Auto-fill subdomain from company name when it changes.
     * Only fills if subdomain is empty (don't overwrite manual edits).
     */
    public function updatedCompanyName(string $value): void
    {
        if (empty($this->subdomain)) {
            $this->subdomain = $this->sanitizeSubdomain($value);
        }
    }

    /**
     * Sanitize subdomain in real-time as the user types.
     * Replaces spaces and special characters with hyphens.
     */
    public function updatedSubdomain(string $value): void
    {
        $this->subdomain = $this->sanitizeSubdomain($value);
    }

    /**
     * Convert a string to a valid subdomain format.
     */
    protected function sanitizeSubdomain(string $value): string
    {
        return strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', trim($value)));
    }

    public function goToStep(int $step): void
    {
        $this->step = $step;
    }

    public function submitStep2(): void
    {
        $this->validate([
            'companyName' => 'required|string|min:2|max:100',
            'subdomain' => 'required|string|min:3|max:30|alpha_dash|unique:companies,subdomain',
            'companyEmail' => 'required|email',
            'companyPhone' => 'nullable|string|max:20',
        ]);

        $this->step = 3;
    }

    public function submitStep3(): void
    {
        $this->validate([
            'adminName' => 'required|string|min:2|max:100',
            'adminEmail' => 'required|email|unique:users,email',
            'adminPassword' => 'required|string|min:8',
            'adminPasswordConfirmation' => 'required|same:adminPassword',
        ]);

        $this->step = 4;
    }

    public function submit(): void
    {
        // Final validation
        $this->validate([
            'companyName' => 'required|string|min:2|max:100',
            'subdomain' => 'required|string|min:3|max:30|alpha_dash',
            'companyEmail' => 'required|email',
            'adminName' => 'required|string|min:2|max:100',
            'adminEmail' => 'required|email',
            'adminPassword' => 'required|string|min:8',
        ]);

        $plan = Plan::findOrFail($this->planId);

        // Store signup request for admin review
        $signup = \App\Models\SignupRequest::create([
            'plan_id' => $this->planId,
            'company_name' => $this->companyName,
            'subdomain' => $this->subdomain,
            'company_email' => $this->companyEmail,
            'company_phone' => $this->companyPhone,
            'admin_name' => $this->adminName,
            'admin_email' => $this->adminEmail,
            'admin_password' => bcrypt($this->adminPassword),
            'status' => 'pending',
            'source' => \App\Models\SignupRequest::SOURCE_SIGNUP,
        ]);

        // Notify internal recipients (configured roles + email addresses).
        app(\App\Services\LeadNotifier::class)->notify($signup);

        session()->flash('success', 'Your signup request has been submitted! We will set up your account and contact you within 24 hours.');

        $this->step = 5;
    }
}
