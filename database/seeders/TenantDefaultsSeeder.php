<?php

namespace Database\Seeders;

use App\Modules\Hr\Database\Seeders\HrRoleSeeder;
use Illuminate\Database\Seeder;
use QuickerFaster\UILibrary\Core\Common\Database\Seeders\NotificationTemplateSeeder;
use QuickerFaster\UILibrary\Services\AccessControl\AccessControlPermissionService;

/**
 * Seeds the defaults every database needs after migrations:
 *
 *   1. Module permission names — model CRUD permissions plus the per-module
 *      `extra` permissions (e.g. clock_in). The AccessControlManager UI calls
 *      Role::hasPermissionTo() for each configured permission and throws
 *      PermissionDoesNotExist (500) when a permission row is missing.
 *   2. Notification / email message templates — library built-ins, templates
 *      discovered from app/Modules/{Module}/Data/notifications.php, and the
 *      explicit per-module *NotificationTemplateSeeder classes.
 *   3. HR role → permission assignments (opt-in). HrRoleSeeder uses
 *      syncPermissions(), which REPLACES a role's permissions, so it must only
 *      run on a fresh tenant — never on every deploy, or it would overwrite
 *      per-tenant customisations made in the Access Control Manager.
 *
 * Idempotent (firstOrCreate based) — safe to run repeatedly.
 */
class TenantDefaultsSeeder extends Seeder
{
    /**
     * @param  bool  $withRoles  Also assign the HR role permissions (destructive sync — fresh tenants only).
     */
    public function run(bool $withRoles = false): void
    {
        AccessControlPermissionService::seedPermissionNames();

        $this->call(NotificationTemplateSeeder::class);
        $this->call($this->moduleTemplateSeeders());

        if ($withRoles) {
            // onlyEmpty: true — only fill roles that have no permissions yet,
            // so re-seeding an existing tenant never overwrites customisations.
            $this->callWith(HrRoleSeeder::class, ['onlyEmpty' => true]);
        }
    }

    /**
     * Entry point for non-Seeder callers (commands, jobs).
     */
    public static function seed(bool $withRoles = false): void
    {
        $seeder = new static();
        $seeder->setContainer(app());
        $seeder->__invoke(['withRoles' => $withRoles]);
    }

    /**
     * Discover the explicit per-module notification-template seeders.
     *
     * @return array<int, class-string<Seeder>>
     */
    protected function moduleTemplateSeeders(): array
    {
        $seeders = [];

        foreach (glob(app_path('Modules/*/Database/Seeders/*NotificationTemplateSeeder.php')) ?: [] as $file) {
            $module = basename(dirname($file, 3));
            $class = 'App\\Modules\\' . $module . '\\Database\\Seeders\\' . basename($file, '.php');

            if (class_exists($class) && is_subclass_of($class, Seeder::class)) {
                $seeders[] = $class;
            }
        }

        sort($seeders);

        return $seeders;
    }
}
