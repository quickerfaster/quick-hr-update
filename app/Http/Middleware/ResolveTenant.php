<?php

namespace App\Http\Middleware;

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

        // Look up the company by subdomain
        $company = $this->findCompanyBySubdomain($subdomain);

        if (!$company) {
            return $next($request);
        }

        // SECURITY: Verify the authenticated user is authorized for this
        // company. Without this check, a user from company A could navigate
        // to company B's subdomain and access their data.
        //
        // We check BEFORE switching databases because $request->user()
        // queries the main database (the switch hasn't happened yet).
        if (!$this->userBelongsToCompany($request, $company)) {
            Log::warning('Tenant access denied — user does not belong to company', [
                'user_id' => $request->user()?->id,
                'user_company_id' => $request->user()?->company_id,
                'requested_company_id' => $company->id,
                'subdomain' => $subdomain,
            ]);

            abort(403, 'You do not have access to this organization.');
        }

        // Level 1: Switch database if this company has a dedicated database
        if (!empty($company->database_name)) {
            $this->switchDatabase($company->database_name, $subdomain);
        }

        // Level 2: Set company context for HasCompanyScope.
        // This runs BEFORE qf.resolve-company-context, which only sets the
        // session when it is empty. By setting it here from the subdomain,
        // we ensure the correct company_id is used even when multiple
        // companies share the same database.
        $this->resolveCompanyContext($company);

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
        // Always treat localhost and IP addresses as central
        if ($host === 'localhost' || $host === '127.0.0.1' || filter_var($host, FILTER_VALIDATE_IP)) {
            return true;
        }

        // Build the central domain list from config + app.url
        $centralDomains = array_merge(
            config('tenancy.central_domains', []),
            [parse_url(config('app.url'), PHP_URL_HOST)],
        );

        return in_array($host, array_filter($centralDomains));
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
        $parts = explode('.', $host);

        // Single-part host (e.g., "localhost") — no subdomain
        if (count($parts) < 2) {
            return null;
        }

        return $parts[0];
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

    /**
     * Set the current_company_id in the session so HasCompanyScope and other
     * session-based consumers use the correct company for this subdomain.
     *
     * This is essential for the multi-company-within-single-database scenario:
     *   client_001 database contains:
     *     ├─ "Acme Nigeria Ltd" (id=1, subdomain=acme)
     *     └─ "Acme Subsidiary"   (id=2, subdomain=subsidiary)
     *
     * Without this, qf.resolve-company-context would resolve company_id from
     * the user's profile, potentially scoping to the wrong company.
     *
     * The session key matches config('ui-library.tenancy.session_key') so
     * qf.resolve-company-context sees it's already set and skips its own
     * user-based resolution.
     */
    protected function resolveCompanyContext($company): void
    {
        $sessionKey = (string) config('ui-library.tenancy.session_key', 'current_company_id');

        // Only set if not already explicitly chosen by the user (e.g., via
        // the company switcher in the UI, which sets this session value).
        if (!session()->has($sessionKey)) {
            session()->put($sessionKey, (int) $company->id);

            Log::debug('Resolved company context from subdomain', [
                'company_id' => $company->id,
                'company_name' => $company->name,
                'subdomain' => $company->subdomain,
            ]);
        }
    }

    /**
     * Verify that the authenticated user (if any) belongs to the resolved
     * company.
     *
     * Unauthenticated users (guests visiting the login page) are always
     * allowed through — they haven't proven identity yet. Super admins
     * (users with company_id = null or who have the 'super_admin' role)
     * are also allowed through to any tenant.
     *
     * The check queries the main database because the database switch
     * hasn't happened yet at this point in the middleware pipeline.
     */
    protected function userBelongsToCompany(Request $request, $company): bool
    {
        $user = $request->user();

        // No authenticated user yet (e.g., login page, password reset) —
        // allow through. The auth guard will handle credential checks.
        if (!$user) {
            return true;
        }

        // Super admins (no company affiliation) can access any tenant
        if ($user->company_id === null) {
            return true;
        }

        // Super admins with the role can access any tenant
        if (method_exists($user, 'hasRole') && $user->hasRole('super_admin')) {
            return true;
        }

        // User's company must match the subdomain's company
        return (int) $user->company_id === (int) $company->id;
    }
}
