<?php

namespace App\Services\Onboarding;

use App\Models\CompanyOnboardingTask;
use App\Modules\Hr\Models\Company;
use App\Modules\Hr\Models\Department;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\Location;
use App\Modules\Policies\Models\CompanyPolicy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use QuickerFaster\UILibrary\Models\Invitation;

/**
 * Persistent, resumable "Getting Started" checklist for a tenant company.
 *
 * Task definitions are config-driven (config/onboarding.php); each task's
 * status (pending / completed / skipped) is persisted per company in the
 * central company_onboarding_tasks table. The checklist is considered
 * resolved when every task is either completed or skipped, at which point the
 * company is marked onboarded (companies.onboarding_completed).
 *
 * Auto-detection lets steps complete themselves when the admin sets things up
 * through the normal UI (e.g. creating a department completes "structure").
 */
class CompanyOnboardingChecklist
{
    /** @var Collection<string, CompanyOnboardingTask> */
    protected Collection $rows;

    /** @var array<string, string>|null */
    protected ?array $statuses = null;

    public function __construct(protected Company $company)
    {
        $this->loadRows();
    }

    public static function forCompany(?Company $company): ?self
    {
        return $company ? new self($company) : null;
    }

    /**
     * Resolve the checklist for an authenticated user's company (central DB).
     */
    public static function forUser($user): ?self
    {
        if (! $user || empty($user->company_id)) {
            return null;
        }

        $company = Company::on('central')->find($user->company_id);

        return $company ? new self($company) : null;
    }

    public function company(): Company
    {
        return $this->company;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        $tasks = array_filter((array) config('onboarding.tasks', []), 'is_array');

        uasort($tasks, fn (array $a, array $b) => ($a['order'] ?? 99) <=> ($b['order'] ?? 99));

        return $tasks;
    }

    /**
     * Whether the checklist has been initialised for this company (i.e. the
     * admin has seen the dashboard widget or opened the guided wizard).
     */
    public function hasStarted(): bool
    {
        return $this->rows->isNotEmpty();
    }

    /**
     * Create the pending task rows for this company (idempotent).
     */
    public function start(): void
    {
        foreach (array_keys($this->definitions()) as $key) {
            CompanyOnboardingTask::query()->firstOrCreate(
                [
                    'company_id' => $this->companyId(),
                    'task_key' => $key,
                ],
                ['status' => CompanyOnboardingTask::STATUS_PENDING],
            );
        }

        $this->loadRows();
    }

    /**
     * Initialise rows, apply auto-detection, and mark the company onboarded
     * once every task is resolved.
     */
    public function sync(): void
    {
        $this->start();

        foreach ($this->definitions() as $key => $definition) {
            $strategy = $definition['detect'] ?? 'manual';

            if ($strategy === 'manual' || ! $this->detect($strategy)) {
                continue;
            }

            $row = $this->rows->get($key);

            if ($row && ! $row->isCompleted()) {
                $row->markCompleted();
            }
        }

        $this->loadRows();
        $this->maybeMarkCompanyComplete();
    }

    /**
     * Task definitions merged with their persisted status and CTA URL.
     *
     * @return array<int, array<string, mixed>>
     */
    public function tasks(): array
    {
        $tasks = [];

        foreach ($this->definitions() as $key => $definition) {
            $status = $this->statusFor($key);

            $tasks[] = [
                'key' => $key,
                'title' => $definition['title'] ?? ucfirst(str_replace('_', ' ', $key)),
                'description' => $definition['description'] ?? '',
                'icon' => $definition['icon'] ?? 'fas fa-circle-check',
                'cta' => $definition['cta'] ?? 'Open',
                'url' => $this->resolveUrl($definition),
                'skippable' => (bool) ($definition['skippable'] ?? true),
                // Auto-detected tasks reflect real setup data (departments,
                // policies, etc.) and re-complete on the next sync, so they
                // are not user-reopenable like manual tasks.
                'auto' => ($definition['detect'] ?? 'manual') !== 'manual',
                'status' => $status,
                'completed' => $status === CompanyOnboardingTask::STATUS_COMPLETED,
                'skipped' => $status === CompanyOnboardingTask::STATUS_SKIPPED,
                'pending' => $status === CompanyOnboardingTask::STATUS_PENDING,
            ];
        }

        return $tasks;
    }

    /**
     * @return array{completed: int, skipped: int, pending: int, total: int, percent: int}
     */
    public function progress(): array
    {
        $total = count($this->definitions());
        $completed = 0;
        $skipped = 0;

        foreach (array_keys($this->definitions()) as $key) {
            $status = $this->statusFor($key);

            if ($status === CompanyOnboardingTask::STATUS_COMPLETED) {
                $completed++;
            } elseif ($status === CompanyOnboardingTask::STATUS_SKIPPED) {
                $skipped++;
            }
        }

        return [
            'completed' => $completed,
            'skipped' => $skipped,
            'pending' => max(0, $total - $completed - $skipped),
            'total' => $total,
            'percent' => $total > 0 ? (int) round(($completed / $total) * 100) : 100,
        ];
    }

    /**
     * Every task has been completed or skipped.
     */
    public function isResolved(): bool
    {
        $definitions = $this->definitions();

        if (empty($definitions)) {
            return true;
        }

        foreach (array_keys($definitions) as $key) {
            if ($this->statusFor($key) === CompanyOnboardingTask::STATUS_PENDING) {
                return false;
            }
        }

        return true;
    }

    public function complete(string $key): void
    {
        if (! array_key_exists($key, $this->definitions())) {
            return;
        }

        $this->rowFor($key)->markCompleted();
        $this->loadRows();
        $this->maybeMarkCompanyComplete();
    }

    public function skip(string $key): void
    {
        $definitions = $this->definitions();

        if (! array_key_exists($key, $definitions)) {
            return;
        }

        // Non-skippable tasks must be completed explicitly.
        if (! ($definitions[$key]['skippable'] ?? true)) {
            return;
        }

        $this->rowFor($key)->markSkipped();
        $this->loadRows();
        $this->maybeMarkCompanyComplete();
    }

    public function reopen(string $key): void
    {
        if (! array_key_exists($key, $this->definitions())) {
            return;
        }

        $this->rowFor($key)->reopen();
        $this->loadRows();
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    protected function companyId(): int
    {
        return (int) $this->company->getKey();
    }

    protected function loadRows(): void
    {
        $this->rows = CompanyOnboardingTask::query()
            ->where('company_id', $this->companyId())
            ->get()
            ->keyBy('task_key');

        $this->statuses = null;
    }

    protected function statusFor(string $key): string
    {
        if ($this->statuses === null) {
            $this->statuses = [];

            foreach (array_keys($this->definitions()) as $taskKey) {
                $this->statuses[$taskKey] = $this->rows->get($taskKey)?->status
                    ?? CompanyOnboardingTask::STATUS_PENDING;
            }
        }

        return $this->statuses[$key] ?? CompanyOnboardingTask::STATUS_PENDING;
    }

    protected function rowFor(string $key): CompanyOnboardingTask
    {
        /** @var CompanyOnboardingTask $row */
        $row = CompanyOnboardingTask::query()->firstOrCreate(
            [
                'company_id' => $this->companyId(),
                'task_key' => $key,
            ],
            ['status' => CompanyOnboardingTask::STATUS_PENDING],
        );

        return $row;
    }

    protected function maybeMarkCompanyComplete(): void
    {
        if (! $this->isResolved() || ! $this->company->needsOnboarding()) {
            return;
        }

        $this->company->markOnboardingComplete();
    }

    protected function resolveUrl(array $definition): string
    {
        $routeName = $definition['route'] ?? null;

        if ($routeName && Route::has($routeName)) {
            return route($routeName);
        }

        if (! empty($definition['url'])) {
            return url($definition['url']);
        }

        return '#';
    }

    /**
     * Run an auto-detection strategy against data set up through the normal UI.
     * Failures are tolerated so a missing table/connection never breaks the
     * dashboard for the admin.
     */
    protected function detect(string $strategy): bool
    {
        try {
            return match ($strategy) {
                'company_profile' => $this->detectCompanyProfile(),
                'structure' => $this->detectStructure(),
                'people' => $this->detectPeople(),
                'policies' => $this->detectPolicies(),
                default => false,
            };
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    protected function detectCompanyProfile(): bool
    {
        // Provisioning already stores the signup email/phone, so only a
        // physical address counts as "the admin completed the profile".
        return trim((string) ($this->company->address ?? '')) !== '';
    }

    protected function detectStructure(): bool
    {
        $companyId = $this->companyId();

        return Department::withoutCompanyScope()->where('company_id', $companyId)->exists()
            || Location::withoutCompanyScope()->where('company_id', $companyId)->exists();
    }

    protected function detectPeople(): bool
    {
        $companyId = $this->companyId();

        return Invitation::withoutCompanyScope()->where('company_id', $companyId)->exists()
            || Employee::withoutCompanyScope()->where('company_id', $companyId)->exists();
    }

    protected function detectPolicies(): bool
    {
        return CompanyPolicy::withoutCompanyScope()
            ->where('company_id', $this->companyId())
            ->exists();
    }
}
