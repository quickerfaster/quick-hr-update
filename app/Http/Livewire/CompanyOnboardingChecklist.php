<?php

namespace App\Http\Livewire;

use App\Services\Onboarding\CompanyOnboardingChecklist as ChecklistService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Persistent "Getting Started" checklist widget for tenant admins.
 *
 * Rendered on the admin dashboard (see
 * resources/views/vendor/qf-core/admin/admin/dashboard.blade.php). Progress is
 * tracked per company via ChecklistService so the admin can skip a step and
 * resume later; the widget disappears once every task is completed or skipped.
 */
class CompanyOnboardingChecklist extends Component
{
    /** @var array<int, array<string, mixed>> */
    public array $tasks = [];

    /** @var array{completed: int, skipped: int, pending: int, total: int, percent: int} */
    public array $progress = [
        'completed' => 0,
        'skipped' => 0,
        'pending' => 0,
        'total' => 0,
        'percent' => 0,
    ];

    public bool $visible = false;

    public bool $resolved = false;

    public string $companyName = '';

    public function mount(): void
    {
        // Initial load applies auto-detection so tasks completed through the
        // normal UI are ticked off.
        $this->load(sync: true);
    }

    public function complete(string $taskKey): void
    {
        $this->service()?->complete($taskKey);

        // Reload state without re-running auto-detection.
        $this->load(sync: false);
    }

    public function skip(string $taskKey): void
    {
        $this->service()?->skip($taskKey);

        $this->load(sync: false);
    }

    public function reopen(string $taskKey): void
    {
        $this->service()?->reopen($taskKey);

        // Do not auto-detect immediately after an explicit user action —
        // otherwise an auto-detected task would flip straight back to
        // completed and Undo would appear to do nothing.
        $this->load(sync: false);
    }

    public function render()
    {
        return view('livewire.company-onboarding-checklist');
    }

    /**
     * Load the checklist state for the current tenant admin.
     *
     * @param  bool  $sync  Apply auto-detection (true on first load only; user
     *                      actions reload state without re-detecting).
     */
    protected function load(bool $sync = false): void
    {
        $this->visible = false;
        $this->resolved = false;

        if (! config('onboarding.enabled', true) || $this->isSharedDemo()) {
            return;
        }

        $service = $this->service();

        if (! $service) {
            return;
        }

        $service->start();

        if ($sync) {
            $service->sync();
        }

        $this->companyName = (string) ($service->company()->name ?? '');
        $this->tasks = $service->tasks();
        $this->progress = $service->progress();
        $this->resolved = $service->isResolved();
        $this->visible = ! $this->resolved && ! empty($this->tasks);
    }

    /**
     * Only a tenant admin (company_admin) may view or change checklist state.
     */
    protected function service(): ?ChecklistService
    {
        $user = Auth::user();

        if (! $user || ! method_exists($user, 'hasRole') || ! $user->hasRole('company_admin')) {
            return null;
        }

        return ChecklistService::forUser($user);
    }

    /**
     * The shared demo sandbox is never onboarded — its login is shared.
     */
    protected function isSharedDemo(): bool
    {
        $demo = config('tenancy.demo_subdomain');

        if (! $demo) {
            return false;
        }

        $label = explode('.', request()->getHost())[0] ?? null;

        return $label === $demo;
    }
}
