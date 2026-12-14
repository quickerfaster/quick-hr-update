<?php

namespace App\Traits;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Trait for queue jobs that need to operate within a specific tenant's
 * database context.
 *
 * Queue jobs run in CLI context with no HTTP request, so the
 * ResolveTenant middleware never executes. This trait restores the
 * tenant database connection and company context from the job payload.
 *
 * Usage:
 *   class ProcessPayrollRun implements ShouldQueue
 *   {
 *       use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
 *       use HasTenantDatabase;
 *
 *       public function __construct(int $payrollRunId)
 *       {
 *           $this->payrollRunId = $payrollRunId;
 *           $this->captureTenantContext();
 *       }
 *
 *       public function handle(): void
 *       {
 *           $this->restoreTenantContext();
 *           // ... queries now hit the correct tenant database
 *       }
 *   }
 */
trait HasTenantDatabase
{
    /**
     * The tenant database name to switch to.
     */
    protected ?string $tenantDatabaseName = null;

    /**
     * The company ID for HasCompanyScope filtering.
     */
    protected ?int $tenantCompanyId = null;

    /**
     * Capture the current tenant context from the HTTP request so it can
     * be restored when the job executes in a CLI process.
     *
     * Call this in __construct() while the HTTP request context is still
     * available (the job is dispatched during a web request).
     */
    public function captureTenantContext(): void
    {
        $this->tenantDatabaseName = Config::get('database.connections.mysql.database');

        $sessionKey = (string) config('ui-library.tenancy.session_key', 'current_company_id');
        $this->tenantCompanyId = session()->get($sessionKey);

        // Only capture non-zero company IDs (0 = "All Companies" mode)
        if ($this->tenantCompanyId === 0) {
            $this->tenantCompanyId = null;
        }
    }

    /**
     * Restore the tenant database connection and company context so
     * queries in the job's handle() method target the correct tenant.
     *
     * Call this at the start of handle().
     */
    public function restoreTenantContext(): void
    {
        // Level 1: Switch database
        if ($this->tenantDatabaseName) {
            Config::set('database.connections.mysql.database', $this->tenantDatabaseName);
            DB::purge('mysql');
            DB::reconnect('mysql');

            Log::debug('Queue job: restored tenant database', [
                'job' => static::class,
                'database' => $this->tenantDatabaseName,
            ]);
        }

        // Level 2: Set company context for HasCompanyScope
        if ($this->tenantCompanyId) {
            $sessionKey = (string) config('ui-library.tenancy.session_key', 'current_company_id');
            session()->put($sessionKey, $this->tenantCompanyId);

            Log::debug('Queue job: restored company context', [
                'job' => static::class,
                'company_id' => $this->tenantCompanyId,
            ]);
        }
    }
}
