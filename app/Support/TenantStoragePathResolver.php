<?php

namespace App\Support;

use App\Modules\Hr\Models\Company;
use App\Modules\Hr\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use QuickerFaster\UILibrary\Contracts\StoragePathResolver;

/**
 * Prefixes uploads with the current tenant database, company and employee.
 *
 * Immutable keys (database name, company id, employee id) drive the path;
 * subdomain and employee number are appended as readable suffixes only.
 */
class TenantStoragePathResolver implements StoragePathResolver
{
    public function resolve(string $configKey, ?Model $record = null, ?string $field = null, array $context = []): string
    {
        $database = (string) config('database.connections.mysql.database', 'central');

        $fields = is_array($context['fields'] ?? null) ? $context['fields'] : [];
        $prefilled = is_array($context['prefilledData'] ?? null) ? $context['prefilledData'] : [];

        $companyId = $this->companyId($record, $fields, $prefilled);
        $subdomain = $this->subdomain($companyId);
        [$employeeId, $employeeNumber] = $this->employee($record, $fields, $prefilled);

        $base = TenantStoragePath::baseFor($configKey);

        return TenantStoragePath::build(
            $database,
            $companyId,
            $subdomain,
            $employeeId,
            $employeeNumber,
            $base
        );
    }

    /**
     * Prefix for private-disk working files (imports, exports).
     *
     * Not part of the StoragePathResolver contract — detected by
     * StoragePath::privatePrefix() via method_exists(). Gives the library's
     * private import/export files the same tenant separation as public uploads.
     */
    public function privatePrefix(): string
    {
        $database = (string) config('database.connections.mysql.database', 'central');

        return 'tenants/' . TenantStoragePath::sanitize($database) . '/private';
    }

    protected function companyId(?Model $record, array $fields, array $prefilled): ?int
    {
        $companyId = $record?->company_id
            ?? ($fields['company_id'] ?? null)
            ?? ($prefilled['company_id'] ?? null);

        if (empty($companyId)) {
            $companyId = session(config('ui-library.tenancy.session_key', 'current_company_id'))
                ?? auth()->user()?->company_id;
        }

        $companyId = (int) $companyId;

        return $companyId > 0 ? $companyId : null;
    }

    protected function subdomain(?int $companyId): ?string
    {
        if (! $companyId) {
            return null;
        }

        try {
            return Company::query()->find($companyId)?->subdomain;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{0: ?int, 1: ?string}
     */
    protected function employee(?Model $record, array $fields, array $prefilled): array
    {
        if ($record instanceof Employee) {
            $id = (int) $record->getKey();

            return [$id > 0 ? $id : null, $record->employee_number];
        }

        $employeeId = null;

        if ($record && ! empty($record->employee_id)) {
            $employeeId = (int) $record->employee_id;
        } elseif ($record && ($record->documentable_type ?? null) === Employee::class && ! empty($record->documentable_id)) {
            $employeeId = (int) $record->documentable_id;
        } elseif (! empty($fields['employee_id'])) {
            $employeeId = (int) $fields['employee_id'];
        } elseif (! empty($prefilled['employee_id'])) {
            $employeeId = (int) $prefilled['employee_id'];
        }

        if ($employeeId) {
            $employee = $this->findEmployee($employeeId);

            return [$employeeId, $employee?->employee_number];
        }

        // ESS uploads: the authenticated employee uploading their own file.
        $user = auth()->user();

        if ($user) {
            $employee = $this->findEmployeeForUser($user);

            if ($employee) {
                return [(int) $employee->getKey(), $employee->employee_number];
            }
        }

        return [null, null];
    }

    protected function findEmployee(int $id): ?Employee
    {
        try {
            return Employee::query()->find($id);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function findEmployeeForUser($user): ?Employee
    {
        try {
            $employee = Employee::query()
                ->where('user_id', $user->getAuthIdentifier())
                ->first();

            if ($employee) {
                return $employee;
            }

            if (! empty($user->email)) {
                return Employee::query()->where('email', $user->email)->first();
            }
        } catch (\Throwable) {
            // Tenant DB may not be active (e.g. platform uploads).
        }

        return null;
    }
}
