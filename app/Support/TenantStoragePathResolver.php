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
    public function resolve(string $configKey, ?Model $record = null, ?string $field = null): string
    {
        $database = (string) config('database.connections.mysql.database', 'central');

        $companyId = $this->companyId($record);
        $subdomain = $this->subdomain($companyId);
        [$employeeId, $employeeNumber] = $this->employee($record);

        $base = str_contains($configKey, '/') ? $configKey : 'uploads/' . $configKey;

        return TenantStoragePath::build(
            $database,
            $companyId,
            $subdomain,
            $employeeId,
            $employeeNumber,
            $base
        );
    }

    protected function companyId(?Model $record): ?int
    {
        $companyId = $record?->company_id
            ?? session(config('ui-library.tenancy.session_key', 'current_company_id'))
            ?? auth()->user()?->company_id;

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
    protected function employee(?Model $record): array
    {
        if ($record instanceof Employee) {
            return [(int) $record->getKey() ?: null, $record->employee_number];
        }

        if ($record && ! empty($record->employee_id)) {
            return [(int) $record->employee_id, null];
        }

        if ($record && ($record->documentable_type ?? null) === Employee::class && ! empty($record->documentable_id)) {
            return [(int) $record->documentable_id, null];
        }

        return [null, null];
    }
}
