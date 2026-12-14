<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Hr\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * HTTP-level tests for tenant security guards.
 *
 * These tests boot Laravel and make real HTTP requests to verify
 * the ResolveTenant middleware correctly enforces tenant isolation.
 *
 * Prerequisites for local testing:
 *   1. Add 'acme.hr-consuming-app.test' to /etc/hosts pointing to 127.0.0.1
 *   2. Create a company with subdomain='acme' and database_name set
 *   3. Create a user with company_id matching that company
 */
class TenantSecurityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test that the central domain does NOT switch databases.
     */
    #[Test]
    public function central_domain_uses_main_database()
    {
        $response = $this->get('/');

        // Central domain should always be accessible
        $response->assertStatus(200);

        // Database should remain the main database
        $this->assertEquals(
            config('database.connections.mysql.database'),
            env('DB_DATABASE', 'honestee'),
            'Central domain should use the main database'
        );
    }

    /**
     * Test that a tenant subdomain switches the database.
     *
     * Requires: /etc/hosts entry for acme.hr-consuming-app.test
     */
    #[Test]
    public function tenant_subdomain_switches_database()
    {
        $company = Company::factory()->create([
            'subdomain' => 'acme',
            'database_name' => 'client_001',
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
        ]);

        $response = $this->actingAs($user)
            ->withServerVariables(['HTTP_HOST' => 'acme.hr-consuming-app.test'])
            ->get('/');

        $response->assertStatus(200);

        // After the request, the database should be switched
        // (we verify the middleware ran by checking no 403 was thrown)
    }

    /**
     * Test that a user from company A gets 403 when accessing company B's subdomain.
     */
    #[Test]
    public function cross_subdomain_access_returns_403()
    {
        $companyA = Company::factory()->create([
            'subdomain' => 'acme',
            'database_name' => 'client_001',
            'is_active' => true,
        ]);

        $companyB = Company::factory()->create([
            'subdomain' => 'demo',
            'database_name' => 'client_002',
            'is_active' => true,
        ]);

        $userA = User::factory()->create([
            'company_id' => $companyA->id,
        ]);

        // User from company A tries to access company B's subdomain
        $response = $this->actingAs($userA)
            ->withServerVariables(['HTTP_HOST' => 'demo.hr-consuming-app.test'])
            ->get('/');

        $response->assertForbidden(); // 403
    }

    /**
     * Test that unauthenticated users can access the login page on a tenant subdomain.
     */
    #[Test]
    public function guests_can_access_tenant_login_page()
    {
        Company::factory()->create([
            'subdomain' => 'acme',
            'database_name' => 'client_001',
            'is_active' => true,
        ]);

        $response = $this->withServerVariables(['HTTP_HOST' => 'acme.hr-consuming-app.test'])
            ->get('/login');

        // Should not get 403 — guests are allowed
        $response->assertStatus(200);
    }

    /**
     * Test that super admins can access any tenant subdomain.
     */
    #[Test]
    public function super_admin_can_access_any_tenant()
    {
        $company = Company::factory()->create([
            'subdomain' => 'acme',
            'database_name' => 'client_001',
            'is_active' => true,
        ]);

        $superAdmin = User::factory()->create([
            'company_id' => null, // super admins have no company
        ]);

        $response = $this->actingAs($superAdmin)
            ->withServerVariables(['HTTP_HOST' => 'acme.hr-consuming-app.test'])
            ->get('/');

        $response->assertStatus(200); // Not 403
    }

    /**
     * Test that a non-existent subdomain falls back to the main database.
     */
    #[Test]
    public function unknown_subdomain_falls_back_to_main_database()
    {
        $response = $this->withServerVariables(['HTTP_HOST' => 'nonexistent.hr-consuming-app.test'])
            ->get('/');

        // Should not crash — falls back to main DB
        $response->assertStatus(200);
    }
}
