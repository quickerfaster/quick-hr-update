<?php

namespace Tests\Unit;

use App\Support\TenantStoragePath;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Pure tests for the tenant/company/employee storage path builder.
 * No Laravel boot required.
 */
class TenantStoragePathTest extends TestCase
{
    #[Test]
    public function builds_tenant_company_employee_path_with_immutable_keys_and_labels()
    {
        $path = TenantStoragePath::build(
            'quickerf_staging_client_001',
            42,
            'acme',
            7,
            'EMP-0007',
            'uploads/hr.employee_profile'
        );

        $this->assertSame(
            'tenants/quickerf_staging_client_001/companies/42-acme/employees/7-EMP-0007/uploads/hr.employee_profile',
            $path
        );
    }

    #[Test]
    public function omits_company_and_employee_segments_when_absent()
    {
        $this->assertSame(
            'tenants/quickerf_widelyhr_staging/uploads/hr.employee_profile',
            TenantStoragePath::build('quickerf_widelyhr_staging', null, null, null, null, 'uploads/hr.employee_profile')
        );

        $this->assertSame(
            'tenants/quickerf_widelyhr_staging/companies/42-acme/documents',
            TenantStoragePath::build('quickerf_widelyhr_staging', 42, 'acme', null, null, 'documents')
        );
    }

    #[Test]
    public function sanitizes_unsafe_segments()
    {
        $path = TenantStoragePath::build(
            'db name/with spaces',
            5,
            'Acme Corp!',
            9,
            'EMP 9/10',
            'uploads/hr.employee_profile'
        );

        $this->assertSame(
            'tenants/db_name_with_spaces/companies/5-Acme_Corp/employees/9-EMP_9_10/uploads/hr.employee_profile',
            $path
        );
    }

    #[Test]
    public function falls_back_to_central_and_unknown_for_empty_values()
    {
        $this->assertSame('tenants/central', TenantStoragePath::build('', null, null, null, null, ''));
        $this->assertSame('unknown', TenantStoragePath::sanitize('!!!'));
    }

    #[Test]
    public function maps_document_config_keys_to_documents_base()
    {
        $this->assertSame('documents', TenantStoragePath::baseFor('hr.document'));
        $this->assertSame('documents', TenantStoragePath::baseFor('employee-documents'));
        $this->assertSame('documents/record_5', TenantStoragePath::baseFor('documents/record_5'));
        $this->assertSame('uploads/hr.employee_profile', TenantStoragePath::baseFor('hr.employee_profile'));
        $this->assertSame('loans/temp', TenantStoragePath::baseFor('loans/temp'));
        $this->assertSame('policies/9', TenantStoragePath::baseFor('policies/9'));
    }
}
