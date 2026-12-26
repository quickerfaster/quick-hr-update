<?php

namespace App\Http\Livewire;

use App\Modules\Hr\Models\Company;
use App\Modules\Hr\Models\Department;
use App\Modules\Hr\Models\Location;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use QuickerFaster\UILibrary\Services\Invitations\InvitationService;

/**
 * Client (tenant) onboarding wizard — the first-login experience for a newly
 * provisioned company admin.
 *
 * Step 1: Company profile (name, address, contact, currency, timezone)
 * Step 2: Structure (departments & office locations)
 * Step 3: Invite employees (optional, skippable)
 * Step 4: Done — mark the company onboarded and go to the dashboard
 *
 * Each step saves independently. The company record is the tenant's primary
 * company, which lives in the CENTRAL database (created by ProvisionAccount),
 * so profile writes and the onboarding flag are applied there. Departments,
 * locations and invitations are tenant data and use the default connection.
 */
class OnboardingWizard extends Component
{
    public int $step = 1;

    // Company profile
    public string $companyName = '';
    public string $companyAddress = '';
    public string $companyEmail = '';
    public string $companyPhone = '';
    public string $companyCurrency = 'NGN';
    public string $companyTimezone = 'Africa/Lagos';

    // Departments
    public array $departments = [['name' => '']];

    // Locations
    public array $locations = [['name' => '', 'address' => '']];

    // Invitations
    public array $invites = [['name' => '', 'email' => '', 'role' => 'employee']];

    public function mount(): void
    {
        $user = Auth::user();

        // Only the tenant admin runs the CLIENT onboarding wizard. Employees
        // (and any other role) must never see it — they have their own
        // post-invitation onboarding. Redirect them to their portal.
        if (! $user || ! $user->hasRole('company_admin')) {
            $this->redirect('/hr/my-portal');

            return;
        }

        $company = $this->company();

        if ($company) {
            $this->companyName = (string) ($company->name ?? '');
            $this->companyAddress = (string) ($company->address ?? '');
            $this->companyEmail = (string) ($company->email ?? '');
            $this->companyPhone = (string) ($company->phone ?? '');
            $this->companyCurrency = (string) ($company->currency_code ?: 'NGN');
            $this->companyTimezone = (string) ($company->timezone ?: 'Africa/Lagos');
        }
    }

    public function render()
    {
        return view('livewire.onboarding-wizard');
    }

    /**
     * The tenant's primary company (central database).
     */
    protected function company(): ?Company
    {
        $user = Auth::user();

        if (! $user || empty($user->company_id)) {
            return null;
        }

        return Company::on('central')->find($user->company_id);
    }

    /**
     * Mark the tenant's onboarding complete as soon as the client finishes
     * the wizard — not only when they click the final button. This prevents
     * the company being left in a "needs onboarding" state if the client
     * closes the browser on the success screen.
     */
    protected function markOnboarded(): void
    {
        $company = $this->company();

        if ($company && $company->needsOnboarding()) {
            $company->markOnboardingComplete();
        }
    }

    // ── Step 1: Company profile ─────────────────────────────────────

    public function saveProfile(): void
    {
        $this->validate([
            'companyName' => 'required|string|min:2|max:150',
            'companyAddress' => 'nullable|string|max:255',
            'companyEmail' => 'nullable|email|max:150',
            'companyPhone' => 'nullable|string|max:30',
            'companyCurrency' => 'required|string|size:3',
            'companyTimezone' => 'required|string|max:50',
        ]);

        $company = $this->company();

        if ($company) {
            $company->forceFill([
                'name' => $this->companyName,
                'address' => $this->companyAddress,
                'email' => $this->companyEmail,
                'phone' => $this->companyPhone,
                'currency_code' => $this->companyCurrency,
                'timezone' => $this->companyTimezone,
            ])->save();
        }

        $this->step = 2;
    }

    // ── Step 2: Departments & locations ─────────────────────────────

    public function addDepartment(): void
    {
        $this->departments[] = ['name' => ''];
    }

    public function removeDepartment(int $index): void
    {
        unset($this->departments[$index]);
        $this->departments = array_values($this->departments);
    }

    public function addLocation(): void
    {
        $this->locations[] = ['name' => '', 'address' => ''];
    }

    public function removeLocation(int $index): void
    {
        unset($this->locations[$index]);
        $this->locations = array_values($this->locations);
    }

    public function saveStructure(): void
    {
        $this->validate([
            'departments.*.name' => 'nullable|string|max:100',
            'locations.*.name' => 'nullable|string|max:100',
            'locations.*.address' => 'nullable|string|max:255',
        ]);

        $companyId = Auth::user()?->company_id;

        foreach ($this->departments as $dept) {
            $name = trim((string) ($dept['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            Department::withoutCompanyScope()->firstOrCreate([
                'company_id' => $companyId,
                'name' => $name,
            ]);
        }

        foreach ($this->locations as $loc) {
            $name = trim((string) ($loc['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            Location::withoutCompanyScope()->firstOrCreate(
                ['company_id' => $companyId, 'name' => $name],
                [
                    'address' => $loc['address'] ?? null,
                    'country_code' => 'NG',
                    'timezone' => $this->companyTimezone,
                ],
            );
        }

        $this->step = 3;
    }

    public function skipStructure(): void
    {
        $this->step = 3;
    }

    // ── Step 3: Invite employees ────────────────────────────────────

    public function addInvite(): void
    {
        $this->invites[] = ['name' => '', 'email' => '', 'role' => 'employee'];
    }

    public function removeInvite(int $index): void
    {
        unset($this->invites[$index]);
        $this->invites = array_values($this->invites);
    }

    public function sendInvites(): void
    {
        $this->validate([
            'invites.*.email' => 'nullable|email',
            'invites.*.role' => 'nullable|string|max:50',
        ]);

        $user = Auth::user();
        $companyId = $user?->company_id;
        $service = app(InvitationService::class);

        foreach ($this->invites as $invite) {
            $email = trim((string) ($invite['email'] ?? ''));

            if ($email === '') {
                continue;
            }

            try {
                $service->create(
                    $email,
                    $invite['role'] ?: 'employee',
                    null,
                    null,
                    $user?->id,
                    $companyId,
                );
            } catch (\Throwable $e) {
                // A single failed invite must not block onboarding.
                Log::warning('Onboarding invitation failed', [
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Mark onboarding complete now — the client has finished the wizard.
        // (The final "Go to Dashboard" button is just a redirect.)
        $this->markOnboarded();

        $this->step = 4;
    }

    public function skipInvites(): void
    {
        $this->markOnboarded();

        $this->step = 4;
    }

    // ── Step 4: Done ────────────────────────────────────────────────

    public function finish()
    {
        $company = $this->company();

        if ($company) {
            $company->markOnboardingComplete();
        }

        return redirect()->to('/admin/dashboard');
    }
}
