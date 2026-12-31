<?php

namespace App\Support;

/**
 * Builds tenant/company/employee-scoped storage paths.
 *
 * Layout:
 *   tenants/{database}/companies/{company_id}-{subdomain}/employees/{employee_id}-{employee_number}/{base}
 *
 * Immutable identifiers (database name, company id, employee id) are the path
 * keys; human labels (subdomain, employee number) are optional suffixes so a
 * rename never breaks ownership. Pure static helper — no Laravel boot needed.
 */
class TenantStoragePath
{
    public static function build(
        string $database,
        ?int $companyId = null,
        ?string $subdomain = null,
        ?int $employeeId = null,
        ?string $employeeNumber = null,
        string $base = ''
    ): string {
        $segments = ['tenants', self::sanitize($database !== '' ? $database : 'central')];

        if ($companyId) {
            $segments[] = 'companies';
            $segments[] = self::sanitize($companyId . ($subdomain ? '-' . $subdomain : ''));
        }

        if ($employeeId) {
            $segments[] = 'employees';
            $segments[] = self::sanitize($employeeId . ($employeeNumber ? '-' . $employeeNumber : ''));
        }

        $base = trim($base, '/');
        if ($base !== '') {
            foreach (explode('/', $base) as $segment) {
                $segment = self::sanitize($segment);
                if ($segment !== '') {
                    $segments[] = $segment;
                }
            }
        }

        return implode('/', $segments);
    }

    /**
     * Map a DataTable/wizard config key to its storage base folder.
     */
    public static function baseFor(string $configKey): string
    {
        $configKey = trim($configKey);

        if ($configKey === 'hr.document' || $configKey === 'employee-documents') {
            return 'documents';
        }

        if (str_starts_with($configKey, 'documents')) {
            return trim($configKey, '/');
        }

        return str_contains($configKey, '/') ? trim($configKey, '/') : 'uploads/' . $configKey;
    }

    public static function sanitize(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9._-]/', '_', $value) ?? '';
        $value = trim($value, '._-');

        return $value !== '' ? $value : 'unknown';
    }
}
