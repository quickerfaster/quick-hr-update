<?php

namespace App\Jobs;

use App\Models\DatabasePool;
use App\Models\SignupRequest;
use App\Models\Subscription;
use App\Notifications\WelcomeNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;

class ProvisionAccount implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /**
     * Release the unique lock after 5 minutes even if the worker dies,
     * so a stuck lock can never block a legitimate retry forever.
     */
    public int $uniqueFor = 300;

    public function __construct(
        protected int $signupRequestId
    ) {}

    /**
     * Only one ProvisionAccount job per signup may be queued at a time —
     * a second dispatch (e.g. a rapid double-click) is ignored.
     */
    public function uniqueId(): string
    {
        return 'provision-signup-' . $this->signupRequestId;
    }

    public function handle(): void
    {
        $signup = SignupRequest::findOrFail($this->signupRequestId);

        // Idempotency guard: never re-provision a request that has already
        // reached a final state.
        if (in_array($signup->status, ['approved', 'rejected', 'converted'], true)) {
            Log::info('ProvisionAccount skipped — request already finalised', [
                'signup_id' => $signup->id,
                'status' => $signup->status,
            ]);

            return;
        }

        Log::info('Provisioning account', [
            'signup_id' => $signup->id,
            'company' => $signup->company_name,
            'subdomain' => $signup->subdomain,
        ]);

        // Wrap provisioning in a transaction so a failure at any step
        // rolls back the entire process — no orphaned companies, users,
        // or half-assigned databases left in an inconsistent state.
        $databaseName = null;
        DB::transaction(function () use ($signup, &$databaseName) {
            // 1. Get next available database from pool (locking handled
            //    by DatabasePool::getNextAvailable())
            $pool = DatabasePool::getNextAvailable();

            if (!$pool) {
                Log::error('No available databases in pool! Provisioning failed.', [
                    'signup_id' => $signup->id,
                ]);
                throw new \RuntimeException('No available databases in pool. Please add more databases.');
            }

            // 2. Assign database
            $databaseName = $pool->database_name;

            // 3. Run migrations on the client database
            $this->runMigrations($databaseName);

            // 4. Create company record in main DB
            $companyId = DB::table('companies')->insertGetId([
                'name' => $signup->company_name,
                'subdomain' => $signup->subdomain,
                'email' => $signup->company_email,
                'phone' => $signup->company_phone,
                'database_name' => $databaseName,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 5. Create admin user in the MAIN database
            $userId = DB::table('users')->insertGetId([
                'name' => $signup->admin_name,
                'email' => $signup->admin_email,
                'password' => $signup->admin_password, // already bcrypt hashed
                'company_id' => $companyId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 5b. Replicate the user into the TENANT database so authentication
            //     works after ResolveTenant switches the default connection.
            //     Without this, SessionGuard::retrieveById() queries the tenant
            //     DB and finds no user → auth fails on every request.
            $tenantUserId = $userId;

            if ($databaseName) {
                $tenant = DB::connection('client');

                // Idempotent: tenant writes are NOT part of the main-DB
                // transaction, so a previous partial run can leave this user
                // behind. Upsert by email so a retry never fails on the
                // unique index.
                $existing = $tenant->table('users')->where('email', $signup->admin_email)->first();

                if ($existing) {
                    $tenant->table('users')->where('id', $existing->id)->update([
                        'name' => $signup->admin_name,
                        'password' => $signup->admin_password,
                        'company_id' => $companyId,
                        'updated_at' => now(),
                    ]);
                    $tenantUserId = $existing->id;
                } else {
                    $tenant->table('users')->insert([
                        'id' => $userId,
                        'name' => $signup->admin_name,
                        'email' => $signup->admin_email,
                        'password' => $signup->admin_password,
                        'company_id' => $companyId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                Log::info('User replicated to tenant database', [
                    'user_id' => $tenantUserId,
                    'database' => $databaseName,
                ]);
            }

            // 5c. Replicate the company into the TENANT database so foreign
            //     keys (departments.company_id, locations.company_id, etc.)
            //     are satisfied. Without this, the onboarding wizard fails
            //     with an integrity constraint violation because the tenant
            //     DB's companies table has no matching row.
            if ($databaseName) {
                $tenant = DB::connection('client');

                $existingCompany = $tenant->table('companies')
                    ->where('id', $companyId)
                    ->first();

                if ($existingCompany) {
                    $tenant->table('companies')->where('id', $companyId)->update([
                        'name' => $signup->company_name,
                        'subdomain' => $signup->subdomain,
                        'email' => $signup->company_email,
                        'phone' => $signup->company_phone,
                        'database_name' => $databaseName,
                        'is_active' => true,
                        'updated_at' => now(),
                    ]);
                } else {
                    $tenant->table('companies')->insert([
                        'id' => $companyId,
                        'name' => $signup->company_name,
                        'subdomain' => $signup->subdomain,
                        'email' => $signup->company_email,
                        'phone' => $signup->company_phone,
                        'database_name' => $databaseName,
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                Log::info('Company replicated to tenant database', [
                    'company_id' => $companyId,
                    'database' => $databaseName,
                ]);
            }

            // 6. Assign the company_admin role.
            //    CRITICAL: the role must exist AND be assigned in the TENANT
            //    database — that's where the user authenticates and where roles
            //    drive access control / redirects. The platform-staff migration
            //    only seeds platform roles there, so create company_admin on
            //    demand. Gate::before grants company_admin all permissions, so
            //    no per-permission seeding is needed. Also assign in the main
            //    DB to keep the replica consistent.
            foreach ([[null, $userId], ['client', $tenantUserId]] as [$connection, $modelId]) {
                $db = DB::connection($connection);

                $role = $db->table('roles')->where('name', 'company_admin')->first();
                $roleId = $role
                    ? $role->id
                    : $db->table('roles')->insertGetId([
                        'name' => 'company_admin',
                        'guard_name' => 'web',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                $db->table('model_has_roles')->insertOrIgnore([
                    'role_id' => $roleId,
                    'model_type' => 'App\Models\User',
                    'model_id' => $modelId,
                ]);
            }

            // 6b. Seed HR roles in the TENANT database. The platform-staff
            //     migration seeds platform roles (super_admin, etc.), but HR
            //     roles (employee, hr_manager, supervisor, recruiter,
            //     payroll_officer) are only created by HrRoleSeeder which is
            //     not run during tenant provisioning. Without these, invitation
            //     acceptance fails with "RoleDoesNotExist: employee".
            if ($databaseName) {
                $hrRoles = ['employee', 'hr_manager', 'supervisor', 'recruiter', 'payroll_officer'];
                $tenant = DB::connection('client');

                foreach ($hrRoles as $roleName) {
                    $tenant->table('roles')->insertOrIgnore([
                        'name' => $roleName,
                        'guard_name' => 'web',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                Log::info('HR roles seeded in tenant database', [
                    'database' => $databaseName,
                ]);
            }

            // 7. Create subscription — only when a plan is set. Demo/manual
            //    requests carry no plan and must be converted (not approved);
            //    this guard also prevents a NOT NULL plan_id crash.
            if ($signup->plan_id) {
                Subscription::create([
                    'company_id' => $companyId,
                    'plan_id' => $signup->plan_id,
                    'status' => 'active',
                    'billing_cycle' => 'monthly',
                    'trial_ends_at' => now()->addDays(14),
                    'starts_at' => now(),
                ]);
            }

            // 8. Mark database as assigned
            $pool->update([
                'status' => 'assigned',
                'company_id' => $companyId,
                'assigned_at' => now(),
            ]);

            // 9. Update signup request
            $signup->update(['status' => 'approved']);

            // 10. Send welcome email (if this fails we log it but don't
            //     roll back provisioning — the account is already set up).
            //     For demo-converted (admin-provisioned) accounts the password
            //     was auto-generated, so generate a tenant password-reset link
            //     instead of emailing a plaintext password.
            try {
                $user = \App\Models\User::find($userId);
                if ($user) {
                    $adminProvisioned = $signup->wasConvertedFromDemo();
                    $setPasswordUrl = $adminProvisioned
                        ? $this->createTenantPasswordResetLink($signup)
                        : null;

                    $user->notify(new WelcomeNotification(
                        $signup->company_name,
                        $signup->subdomain,
                        $signup->admin_name,
                        $adminProvisioned,
                        $setPasswordUrl,
                    ));
                }
            } catch (\Exception $e) {
                Log::warning('Welcome email failed', ['error' => $e->getMessage()]);
            }

            // 11. Check pool level
            $available = DatabasePool::availableCount();
            if ($available <= 3) {
                Log::warning("Database pool low: {$available} remaining. Please add more databases.");
            }

            Log::info('Account provisioned successfully', [
                'signup_id' => $signup->id,
                'company_id' => $companyId,
                'database' => $databaseName,
            ]);
        });

        // Seed module permission names into the tenant database AFTER the
        // main transaction commits. Tenant provisioning creates roles but
        // never seeds the module permission names (including per-module
        // `extra` permissions such as `clock_in`), which makes the
        // AccessControlManager UI throw PermissionDoesNotExist (500) on
        // /admin/access-control-management. Failure-safe: seeding is
        // idempotent and never fails provisioning.
        if ($databaseName) {
            $this->seedTenantPermissions($databaseName);
        }
    }

    /**
     * Seed module permission names into a tenant database.
     *
     * Temporarily points the default connection at the tenant database so the
     * Spatie Permission model writes there, then restores the central
     * connection. Never throws — a failure is logged so provisioning still
     * succeeds (the deploy-time `tenants:seed-permissions` step is a backstop).
     */
    protected function seedTenantPermissions(string $databaseName): void
    {
        $originalDatabase = config('database.connections.mysql.database');

        try {
            config(['database.connections.mysql.database' => $databaseName]);
            DB::purge('mysql');
            DB::reconnect('mysql');

            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
            \QuickerFaster\UILibrary\Services\AccessControl\AccessControlPermissionService::seedPermissionNames();

            Log::info('Tenant permissions seeded', ['database' => $databaseName]);
        } catch (\Throwable $e) {
            Log::warning('Tenant permission seeding failed', [
                'database' => $databaseName,
                'error' => $e->getMessage(),
            ]);
        } finally {
            config(['database.connections.mysql.database' => $originalDatabase]);
            DB::purge('mysql');
            DB::reconnect('mysql');
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    /**
     * Run migrations on the client's database.
     *
     * Runs both core migrations (database/migrations/) and all module
     * migrations (app/Modules/* /Database/Migrations/). Module migrations
     * are discovered automatically so new modules are included without
     * code changes.
     */
    /**
     * Create a password-reset token in the TENANT database and return the
     * reset URL on the tenant subdomain.
     *
     * Used for admin-provisioned (demo → signup) accounts so the user sets
     * their own password rather than receiving a plaintext one by email.
     * The token is stored hashed, matching Laravel's DatabaseTokenRepository.
     */
    protected function createTenantPasswordResetLink(SignupRequest $signup): ?string
    {
        try {
            $token = \Illuminate\Support\Str::random(64);

            DB::connection('client')->table('password_reset_tokens')->updateOrInsert(
                ['email' => $signup->admin_email],
                [
                    'token' => \Illuminate\Support\Facades\Hash::make($token),
                    'created_at' => now(),
                ],
            );

            $domain = config('tenancy.app_domain', 'widelyhr.com');

            // Use http:// on local (php artisan serve doesn't do TLS) and
            // include the port so the link works out of the box.
            $scheme = app()->environment('local') ? 'http' : 'https';
            $port = app()->environment('local') ? ':8000' : '';

            return "{$scheme}://{$signup->subdomain}.{$domain}{$port}/reset-password/{$token}?email="
                . urlencode($signup->admin_email);
        } catch (\Throwable $e) {
            Log::warning('Failed to create tenant password reset link', [
                'signup_id' => $signup->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    protected function runMigrations(string $databaseName): void
    {
        // Switch to client database connection
        config(['database.connections.client' => [
            'driver' => 'mysql',
            'host' => config('database.connections.mysql.host'),
            'port' => config('database.connections.mysql.port'),
            'database' => $databaseName,
            'username' => config('database.connections.mysql.username'),
            'password' => config('database.connections.mysql.password'),
        ]]);

        DB::purge('client');

        // Use the Migrator directly to ensure ALL registered migration
        // paths (from all service providers' loadMigrationsFrom() calls)
        // are discovered and run on the client connection.
        // This mirrors how the migrate Artisan command discovers paths.
        /** @var \Illuminate\Database\Migrations\Migrator $migrator */
        $migrator = app('migrator');

        $paths = array_merge(
            $migrator->paths(),
            [database_path('migrations')]
        );

        $migrator->usingConnection('client', function () use ($migrator, $paths) {
            // Ensure the migrations tracking table exists in the tenant DB.
            // The MigrateCommand does this automatically, but when calling
            // the Migrator directly, we must create the repository first.
            $repository = $migrator->getRepository();
            if (!$repository->repositoryExists()) {
                $repository->createRepository();
            }

            $migrator->run($paths);
        });

        Log::info('Migrations completed', [
            'database' => $databaseName,
            'paths_count' => count($paths),
        ]);
    }

}
