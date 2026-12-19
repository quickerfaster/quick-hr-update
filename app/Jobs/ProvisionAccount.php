<?php

namespace App\Jobs;

use App\Models\DatabasePool;
use App\Models\SignupRequest;
use App\Models\Subscription;
use App\Notifications\WelcomeNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;

class ProvisionAccount implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        protected int $signupRequestId
    ) {}

    public function handle(): void
    {
        $signup = SignupRequest::findOrFail($this->signupRequestId);

        Log::info('Provisioning account', [
            'signup_id' => $signup->id,
            'company' => $signup->company_name,
            'subdomain' => $signup->subdomain,
        ]);

        // Wrap provisioning in a transaction so a failure at any step
        // rolls back the entire process — no orphaned companies, users,
        // or half-assigned databases left in an inconsistent state.
        DB::transaction(function () use ($signup) {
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
            if ($databaseName) {
                DB::connection('client')->table('users')->insert([
                    'id' => $userId,
                    'name' => $signup->admin_name,
                    'email' => $signup->admin_email,
                    'password' => $signup->admin_password,
                    'company_id' => $companyId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                Log::info('User replicated to tenant database', [
                    'user_id' => $userId,
                    'database' => $databaseName,
                ]);
            }

            // 6. Assign admin role
            $adminRole = DB::table('roles')->where('name', 'company_admin')->first();
            if ($adminRole) {
                DB::table('model_has_roles')->insert([
                    'role_id' => $adminRole->id,
                    'model_type' => 'App\Models\User',
                    'model_id' => $userId,
                ]);
            }

            // 7. Create subscription
            Subscription::create([
                'company_id' => $companyId,
                'plan_id' => $signup->plan_id,
                'status' => 'active',
                'billing_cycle' => 'monthly',
                'trial_ends_at' => now()->addDays(14),
                'starts_at' => now(),
            ]);

            // 8. Mark database as assigned
            $pool->update([
                'status' => 'assigned',
                'company_id' => $companyId,
                'assigned_at' => now(),
            ]);

            // 9. Update signup request
            $signup->update(['status' => 'approved']);

            // 10. Send welcome email (outside the transaction? No —
            //     if this fails we log it but don't roll back
            //     provisioning, since the account is already set up.)
            try {
                $user = \App\Models\User::find($userId);
                if ($user) {
                    $user->notify(new WelcomeNotification(
                        $signup->company_name,
                        $signup->subdomain,
                        $signup->admin_name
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
    }

    /**
     * Run migrations on the client's database.
     *
     * Runs both core migrations (database/migrations/) and all module
     * migrations (app/Modules/* /Database/Migrations/). Module migrations
     * are discovered automatically so new modules are included without
     * code changes.
     */
    protected function runMigrations(string $databaseName): void
    {
        // Switch to client database and run migrations.
        // Uses config() instead of env() for reliability in queued jobs
        // and to respect runtime configuration overrides.
        config(['database.connections.client' => [
            'driver' => 'mysql',
            'host' => config('database.connections.mysql.host'),
            'port' => config('database.connections.mysql.port'),
            'database' => $databaseName,
            'username' => config('database.connections.mysql.username'),
            'password' => config('database.connections.mysql.password'),
        ]]);

        DB::purge('client');

        // Discover all migration paths: core + all active modules
        $paths = $this->discoverMigrationPaths();

        Artisan::call('migrate', [
            '--database' => 'client',
            '--force' => true,
            '--path' => $paths,
        ]);

        Log::info('Migrations completed', [
            'database' => $databaseName,
            'paths_count' => count($paths),
        ]);
    }

    /**
     * Discover all migration paths that should run on tenant databases.
     *
     * Includes:
     *   - database/migrations (core Laravel + app migrations)
     *   - app/Modules/* /Database/Migrations (all active module migrations)
     *
     * @return array<int, string>
     */
    protected function discoverMigrationPaths(): array
    {
        $paths = ['database/migrations'];

        $modulesPath = app_path('Modules');
        if (!is_dir($modulesPath)) {
            return $paths;
        }

        foreach (scandir($modulesPath) as $module) {
            if ($module === '.' || $module === '..') {
                continue;
            }

            $migrationPath = app_path("Modules/{$module}/Database/Migrations");
            if (is_dir($migrationPath)) {
                $paths[] = "app/Modules/{$module}/Database/Migrations";
            }
        }

        // Library migrations (vendor/quicker-faster/ui-library/Database/Migrations)
        // contains documents, workflows, notifications, exports, imports,
        // announcements, and other core tables used by tenant modules.
        $libraryPath = base_path('vendor/quicker-faster/ui-library/Database/Migrations');
        if (is_dir($libraryPath)) {
            $paths[] = 'vendor/quicker-faster/ui-library/Database/Migrations';
        }

        // Library dependencies migrations (roles, users, jobs, etc.)
        $depsPath = base_path('vendor/quicker-faster/ui-library/dependencies/database/migrations');
        if (is_dir($depsPath)) {
            $paths[] = 'vendor/quicker-faster/ui-library/dependencies/database/migrations';
        }

        return $paths;
    }
}
