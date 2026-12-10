<?php

namespace App\Http\Livewire;

use Livewire\Component;

/**
 * Post-signup onboarding wizard.
 *
 * Guides new clients through initial setup after their account is provisioned.
 *
 * Step 1: Company Profile (logo, address, currency, timezone)
 * Step 2: Departments & Locations
 * Step 3: Invite Employees
 * Step 4: Done — go to dashboard
 */
class OnboardingWizard extends Component
{
    public int $step = 1;

    // Company Profile
    public string $companyAddress = '';
    public string $companyCurrency = 'NGN';
    public string $companyTimezone = 'Africa/Lagos';

    // Departments
    public array $departments = [['name' => '']];

    // Locations
    public array $locations = [['name' => '', 'address' => '']];

    // Invitations
    public array $invites = [['name' => '', 'email' => '', 'role' => 'employee']];

    public function render()
    {
        return view('livewire.onboarding-wizard')->layout('layouts.guest');
    }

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

    public function addInvite(): void
    {
        $this->invites[] = ['name' => '', 'email' => '', 'role' => 'employee'];
    }

    public function removeInvite(int $index): void
    {
        unset($this->invites[$index]);
        $this->invites = array_values($this->invites);
    }

    public function goToStep(int $step): void
    {
        $this->step = $step;
    }

    public function complete(): void
    {
        // In a full implementation, this would:
        // 1. Save company profile settings
        // 2. Create departments and locations
        // 3. Send employee invitations
        // For Phase 4 MVP, we just show the success screen

        $this->step = 5;
    }
}
