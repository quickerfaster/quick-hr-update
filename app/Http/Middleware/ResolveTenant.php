<?php

namespace App\Http\Middleware;

use App\Support\TenantHost;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Resolves the tenant database connection AND company context based on the
 * request subdomain.
 *
 * When a user visits acme.widelyhr.com, this middleware:
 *   1. Switches the database connection to the client-specific database
 *   2. Sets the current_company_id in the session for HasCompanyScope
 *
 * The central domain (widelyhr.com) continues using the main database for
 * signup, billing, and system administration.
 *
 * Architecture:
 *   Level 1: Database-per-client (database switch)
 *   Level 2: Company scoping via HasCompanyScope (session company_id)
 *
 * Both levels are resolved from the subdomain to ensure correct isolation
 * even when multiple companies share a single database.
 */
class ResolveTenant
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        $host = $request->getHost();

        // Central domains — use the main database (no switching)
        if ($this->isCentralDomain($host)) {
            return $next($request);
        }

        // Extract subdomain from host (e.g., "acme" from "acme.widelyhr.com")
        $subdomain = $this->extractSubdomain($host);

        if (!$subdomain) {
            return $next($request);
        }

        // Shared demo environment — config-driven, no company lookup needed.
        // demo.widelyhr.com always routes to the pre-seeded demo database.
        // The demo database is a permanent fixture and is NOT in the
        // database_pool table.
        if ($subdomain === config('tenancy.demo_subdomain')) {
            $request->attributes->set('tenancy.host_type', 'demo');

            $this->switchDatabase(config('tenancy.demo_database'), $subdomain);
            return $next($request);
        }

        // Look up the company by subdomain to find the tenant database.
        // The subdomain maps to a database, NOT a specific company.
        // Multiple companies can (and typically do) share one database.
        $company = $this->findCompanyBySubdomain($subdomain);

        if (!$company) {
            // An unknown subdomain under the configured app domain must not
            // serve the central landing page / app.
            if (TenantHost::isUnderAppDomain($host)) {
                abort(404);
            }

            // Non-app-domain hostnames (e.g. local dev hr-consuming-app.test)
            // are treated as central — let them fall through to the main DB.
            return $next($request);
        }

        // Tag the request so RedirectTenantHome can keep the marketing site
        // on the central domain.
        $request->attributes->set('tenancy.host_type', 'tenant');

        // Level 1: Switch database if this company has a dedicated database.
        // This is the ONLY responsibility of ResolveTenant — database routing.
        // Company context (Level 2) is handled by qf.resolve-company-context
        // which runs after auth in each route group.
        //
        // Security: Database isolation is the security boundary. A user from
        // client_001 cannot access client_002 data because their user record
        // doesn't exist in the client_002 database → auth fails.
        if (!empty($company->database_name)) {
            $this->switchDatabase($company->database_name, $subdomain);
        }

        return $next($request);
    }

    /**
     * Determine if the given host is a central (non-tenant) domain.
     *
     * Central domains use the main database — no database switching or
     * company context resolution occurs.
     *
     * The list of central domains is configured in config/tenancy.php.
     * Localhost and IP addresses are always treated as central.
     */
    protected function isCentralDomain(string $host): bool
    {
        return TenantHost::isCentral($host);
    }

    /**
     * Extract the subdomain from a hostname.
     *
     * Examples:
     *   "acme.widelyhr.com" → "acme"
     *   "acme.staging.widelyhr.com" → "acme"
     *   "widelyhr.com" → null
     */
    protected function extractSubdomain(string $host): ?string
    {
        return TenantHost::subdomain($host);
    }

    /**
     * Find a company by its subdomain.
     *
     * @return object|null
     */
    protected function findCompanyBySubdomain(string $subdomain)
    {
        return \App\Modules\Hr\Models\Company::where('subdomain', $subdomain)->first();
    }

    /**
     * Switch the default database connection to the tenant's database.
     */
    protected function switchDatabase(string $databaseName, string $subdomain): void
    {
        Config::set('database.connections.mysql.database', $databaseName);
        DB::purge('mysql');
        DB::reconnect('mysql');

        Log::debug('Switched database for tenant', [
            'subdomain' => $subdomain,
            'database' => $databaseName,
        ]);
    }

}
