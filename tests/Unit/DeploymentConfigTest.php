<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests the cPanel separate-repo deployment configuration:
 *   - .cpanel.yml (separate repo clone → clean sync into app folder,
 *     preserved .env/uploads/vendor/caches, staging guards, docroot asset
 *     symlinks, local-path composer handling for feature branches),
 *   - worker.sh (script-relative project dir),
 *   - deploy/docroot templates (production/staging index.php + rewrite rules),
 *   - deploy/env.*.example (quickerf_ databases, tenancy values, staging demo off),
 *   - Database\Seeders\ProductionSeeder (safe central seeding),
 *   - composer.json classmap exclusions for tests,
 *   - pool auto-seed prefix guard + demo reset guards.
 *
 * Structure/content checks only — no Laravel boot.
 */
class DeploymentConfigTest extends TestCase
{
    // =================================================================
    // .cpanel.yml
    // =================================================================

    #[Test]
    public function cpanel_yml_uses_separate_repo_and_clean_sync_layout()
    {
        $yml = $this->read('.cpanel.yml');

        // Repository clone is separate from the app folder.
        $this->assertStringContainsString('export REPOPATH="$(pwd)"', $yml);
        $this->assertStringContainsString('/home/quickerf/repos/widelyhr_staging', $yml);
        $this->assertStringContainsString('/home/quickerf/repos/widelyhr', $yml);
        $this->assertStringContainsString('export DEPLOYPATH=/home/quickerf/widelyhr_staging', $yml);
        $this->assertStringContainsString('export DEPLOYPATH=/home/quickerf/widelyhr', $yml);
        $this->assertStringContainsString('/home/quickerf/public_html/widelyhr.com', $yml);
        $this->assertStringContainsString('/home/quickerf/public_html/_wildcard_.widelyhr.com', $yml);
        $this->assertStringContainsString('/home/quickerf/public_html/demo.widelyhr.com', $yml);
        $this->assertStringContainsString('/home/quickerf/public_html/staging.widelyhr.com', $yml);

        // Refuses to run when the repo was cloned directly into the app folder.
        $this->assertStringContainsString('if [ "$REPOPATH" = "$DEPLOYPATH" ]', $yml);
        $this->assertStringContainsString('repository folder equals app folder', $yml);
        $this->assertStringContainsString('$DEPLOYPATH/.git exists', $yml);

        // Pulls the repo clone, then syncs into the app folder.
        $this->assertStringContainsString('/usr/bin/git pull --ff-only', $yml);
        $this->assertStringContainsString('git pull exit code:', $yml);
        $this->assertStringContainsString('RSYNC_BIN', $yml);
        $this->assertStringContainsString('-a --delete', $yml);
        $this->assertStringContainsString('tar -cf -', $yml); // fallback when rsync is unavailable
        $this->assertStringContainsString('sync exit code:', $yml);

        // Protected files/directories on sync.
        foreach ([
            "--exclude='/.env'",
            "--exclude='/.env.backup'",
            "--exclude='/.env.bak'",
            "--exclude='/.cpanel.yml'",
            "--exclude='/vendor/'",
            "--exclude='/storage/'",
            "--exclude='/bootstrap/cache/'",
            "--exclude='/public/build/'",
            "--exclude='/public/storage'",
            "--include='/public/downloads/index.php'",
            "--exclude='/public/downloads/*'",
        ] as $pattern) {
            $this->assertStringContainsString($pattern, $yml, "Missing sync protection: {$pattern}");
        }

        // Old unrelated deployment paths must stay gone.
        $this->assertStringNotContainsString('/home/quickerf/quick_hr', $yml);
        $this->assertStringNotContainsString('agriwatts', $yml);
    }

    #[Test]
    public function cpanel_yml_runs_the_safe_deploy_pipeline()
    {
        $yml = $this->read('.cpanel.yml');

        $this->assertStringContainsString('artisan migrate --force', $yml);
        $this->assertStringContainsString('db:seed --class=ProductionSeeder --force', $yml);
        $this->assertStringContainsString('scripts/clear-tenant-model-config-cache.php', $yml);
        $this->assertStringContainsString('artisan queue:restart', $yml);
        $this->assertStringContainsString('artisan optimize:clear', $yml);
        $this->assertStringContainsString('artisan package:discover', $yml);
        $this->assertStringContainsString('artisan key:generate --force', $yml);

        // Storage/bootstrap cache skeleton must be created before any artisan
        // command (key:generate fails if bootstrap/cache is missing on a fresh sync).
        $skeletonPos = strpos($yml, 'Ensuring storage folders...');
        $keyPos = strpos($yml, 'artisan key:generate --force');
        $this->assertNotFalse($skeletonPos);
        $this->assertNotFalse($keyPos);
        $this->assertLessThan($keyPos, $skeletonPos, 'Storage skeleton must run before key:generate');
        $this->assertStringContainsString('$DEPLOYPATH/bootstrap/cache', $yml);

        // Never run the full dev seeder (default accounts + demo/test data).
        $this->assertStringNotContainsString('db:seed --force', $yml);
        $this->assertStringNotContainsString('UserSeeder', $yml);
        $this->assertStringNotContainsString('DemoDataSeeder', $yml);

        // Never delete tracked test files in direct-clone mode.
        $this->assertStringNotContainsString('rm -rf "$DEPLOYPATH/app/Modules/"*/Tests', $yml);
        $this->assertStringNotContainsString('rm -rf "$DEPLOYPATH/tests"', $yml);
    }

    #[Test]
    public function cpanel_yml_provisions_document_roots_with_copied_assets()
    {
        $yml = $this->read('.cpanel.yml');

        $this->assertStringContainsString('deploy/docroot/index.production.php', $yml);
        $this->assertStringContainsString('deploy/docroot/index.staging.php', $yml);
        $this->assertStringContainsString('deploy/docroot/htaccess-laravel.conf', $yml);
        $this->assertStringContainsString('BEGIN WidelyHR Laravel', $yml);
        $this->assertStringContainsString('ln -sfn "$DEPLOYPATH/storage/app/public" "$DOCROOT/storage"', $yml);

        // Public assets are copied (not symlinked) into the docroot: LiteSpeed
        // returned Laravel 404s for symlinked asset trees even with valid targets.
        $this->assertStringContainsString('for ITEM in "$DEPLOYPATH"/public/*', $yml);
        $this->assertStringContainsString('copy_asset_path()', $yml);
        $this->assertStringContainsString('cp -a "$SRC" "$DST"', $yml);
        $this->assertStringContainsString('if [ -L "$DST" ]; then rm -f "$DST"', $yml);
        $this->assertStringContainsString('rm -rf "$DST"', $yml);
        $this->assertStringContainsString('"$RSYNC_BIN" -a --delete "$SRC/" "$DST/"', $yml);
        $this->assertStringContainsString('Copied docroot asset:', $yml);
        $this->assertStringNotContainsString('ln -sfn "$ITEM" "$DOCROOT/$NAME"', $yml);

        // Legacy app-layout/base-layout request /assets and /bootstrap directly.
        $this->assertStringContainsString('public/vendor/ui-library/assets', $yml);
        $this->assertStringContainsString('public/vendor/ui-library/bootstrap', $yml);
    }

    #[Test]
    public function cpanel_yml_handles_local_path_repo_for_server_composer_install()
    {
        $yml = $this->read('.cpanel.yml');

        $this->assertStringContainsString('"type": "path"', $yml);
        $this->assertStringContainsString('https://github.com/quickerfaster/ui-library', $yml);
        $this->assertStringContainsString('"dev-main"', $yml);
        $this->assertStringContainsString('update quicker-faster/ui-library', $yml);
        $this->assertStringContainsString('composer.json.deploy-bak', $yml);
        $this->assertStringContainsString('mv -f composer.json.deploy-bak composer.json', $yml);
        $this->assertStringContainsString('install --no-dev --no-scripts --optimize-autoloader', $yml);

        // The lock file must also be inspected — an outdated lock can point at
        // the Windows path repo even when composer.json already uses GitHub VCS.
        $this->assertStringContainsString('grep -q \'"type": "path"\' composer.json composer.lock', $yml);
        $this->assertStringContainsString("grep -q 'C:/Projects/Laravel/ui-library' composer.lock", $yml);

        // Composer failures must abort the deploy before migrations run.
        $this->assertStringContainsString('COMPOSER_EXIT=$?', $yml);
        $this->assertStringContainsString('Aborting deployment.', $yml);
        $this->assertStringContainsString('vendor/autoload.php is missing', $yml);
    }

    #[Test]
    public function composer_lock_resolves_ui_library_from_github_vcs_not_local_path()
    {
        $json = json_decode($this->read('composer.json'), true);
        $lock = json_decode($this->read('composer.lock'), true);

        $this->assertIsArray($json);
        $this->assertIsArray($lock);

        foreach (($json['repositories'] ?? []) as $repository) {
            if (is_array($repository)) {
                $this->assertNotSame('path', $repository['type'] ?? null, 'composer.json must not use a local path repository');
            }
        }

        $uiLibrary = null;
        foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $package) {
            if (($package['name'] ?? null) === 'quicker-faster/ui-library') {
                $uiLibrary = $package;
                break;
            }
        }

        $this->assertNotNull($uiLibrary, 'composer.lock must contain quicker-faster/ui-library');

        $this->assertSame('git', $uiLibrary['source']['type'] ?? null);
        $this->assertSame('https://github.com/quickerfaster/ui-library.git', $uiLibrary['source']['url'] ?? null);
        $this->assertSame('zip', $uiLibrary['dist']['type'] ?? null);
        $this->assertStringContainsString(
            'https://api.github.com/repos/quickerfaster/ui-library/zipball/',
            (string) ($uiLibrary['dist']['url'] ?? '')
        );
    }

    #[Test]
    public function discovery_registrar_skips_module_test_files_for_no_dev_deploys()
    {
        $registrar = new \QuickerFaster\UILibrary\Services\Discovery\DiscoveryRegistrar();
        $method = new \ReflectionMethod($registrar, 'isTestFile');

        $modulePath = $this->basePath() . '/app/Modules/Payroll';

        $this->assertTrue($method->invoke($registrar, $modulePath . '/Tests/Unit/PayrollCalculatorTest.php', $modulePath));
        $this->assertTrue($method->invoke($registrar, $modulePath . '/Tests/TestCase.php', $modulePath));
        $this->assertFalse($method->invoke($registrar, $modulePath . '/Services/Payroll/Countries/NigeriaPayrollCalculator.php', $modulePath));

        // Every PHP file under app/Modules/*/Tests must be skipped: with
        // composer install --no-dev, autoloading them fatals on missing PHPUnit.
        $testDirs = glob($this->basePath() . '/app/Modules/*/Tests', GLOB_ONLYDIR) ?: [];
        $this->assertNotEmpty($testDirs, 'Expected module Tests directories to exist');

        foreach ($testDirs as $testsDir) {
            $moduleDir = dirname($testsDir);
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($testsDir));

            foreach ($iterator as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $this->assertTrue(
                    $method->invoke($registrar, $file->getPathname(), $moduleDir),
                    "DiscoveryRegistrar must skip test file {$file->getPathname()}"
                );
            }
        }
    }

    // =================================================================
    // worker.sh
    // =================================================================

    #[Test]
    public function worker_sh_resolves_project_dir_from_script_location()
    {
        $worker = $this->read('worker.sh');

        $this->assertStringContainsString('PROJECT_DIR="$(cd "$(dirname "$0")" && pwd)"', $worker);
        $this->assertStringNotContainsString('/home/quickerf/agriwatts-demo', $worker);
        $this->assertStringNotContainsString('/home/quickerf/quick_hr', $worker);
        $this->assertStringContainsString('/home/quickerf/widelyhr/worker.sh', $worker);
        $this->assertStringContainsString('/home/quickerf/widelyhr_staging/worker.sh', $worker);
    }

    // =================================================================
    // Docroot templates
    // =================================================================

    #[Test]
    public function docroot_templates_exist_and_point_to_the_right_app_folders()
    {
        $prod = $this->read('deploy/docroot/index.production.php');
        $staging = $this->read('deploy/docroot/index.staging.php');
        $htaccess = $this->read('deploy/docroot/htaccess-laravel.conf');

        $this->assertStringContainsString("'/widelyhr'", $prod);
        $this->assertStringContainsString('handleRequest(Request::capture())', $prod);
        $this->assertStringContainsString('$appPath . \'/vendor/autoload.php\'', $prod);
        $this->assertStringNotContainsString('quick_hr', $prod);

        $this->assertStringContainsString("'/widelyhr_staging'", $staging);
        $this->assertStringContainsString('handleRequest(Request::capture())', $staging);

        $this->assertStringContainsString('BEGIN WidelyHR Laravel', $htaccess);
        $this->assertStringContainsString('RewriteEngine On', $htaccess);
        $this->assertStringContainsString('RewriteRule ^ index.php [L]', $htaccess);
        $this->assertStringContainsString('END WidelyHR Laravel', $htaccess);
    }

    // =================================================================
    // Env examples
    // =================================================================

    #[Test]
    public function production_env_example_matches_cpanel_layout()
    {
        $env = $this->read('deploy/env.production.example');

        $this->assertStringContainsString('APP_ENV=production', $env);
        $this->assertStringContainsString('APP_URL=https://widelyhr.com', $env);
        $this->assertStringContainsString('DB_DATABASE=quickerf_widelyhr', $env);
        $this->assertStringContainsString('DB_USERNAME=quickerf_central_user', $env);
        $this->assertStringContainsString('DB_QUEUE_CONNECTION=central', $env);
        $this->assertStringContainsString('TENANCY_APP_DOMAIN=widelyhr.com', $env);
        $this->assertStringContainsString('TENANCY_CENTRAL_DOMAINS="widelyhr.com,www.widelyhr.com"', $env);
        $this->assertStringContainsString('TENANCY_DEMO_SUBDOMAIN=demo', $env);
        $this->assertStringContainsString('TENANCY_DEMO_DATABASE=quickerf_widelyhr_demo', $env);
        $this->assertStringContainsString('TENANCY_DATABASE_PREFIX=quickerf_', $env);
        $this->assertStringContainsString('PRODUCTION_ADMIN_EMAIL=', $env);
        $this->assertStringContainsString('PRODUCTION_ADMIN_PASSWORD=', $env);
    }

    #[Test]
    public function staging_env_example_matches_cpanel_layout_and_disables_demo()
    {
        $env = $this->read('deploy/env.staging.example');

        $this->assertStringContainsString('APP_ENV=staging', $env);
        $this->assertStringContainsString('APP_URL=https://staging.widelyhr.com', $env);
        $this->assertStringContainsString('DB_DATABASE=quickerf_widelyhr_staging', $env);
        $this->assertStringContainsString('DB_USERNAME=quickerf_central_user', $env);
        $this->assertStringContainsString('TENANCY_APP_DOMAIN=staging.widelyhr.com', $env);
        $this->assertStringContainsString('TENANCY_CENTRAL_DOMAINS="staging.widelyhr.com"', $env);
        $this->assertStringContainsString('TENANCY_DATABASE_PREFIX=quickerf_', $env);
        $this->assertStringContainsString('PRODUCTION_ADMIN_EMAIL=', $env);

        // Demo is disabled on staging (no staging demo DB yet): empty values.
        $this->assertMatchesRegularExpression('/^TENANCY_DEMO_SUBDOMAIN=\s*$/m', $env);
        $this->assertMatchesRegularExpression('/^TENANCY_DEMO_DATABASE=\s*$/m', $env);
        // Must never point staging at production's demo database.
        $this->assertStringNotContainsString('quickerf_widelyhr_demo', $env);
    }

    // =================================================================
    // ProductionSeeder
    // =================================================================

    #[Test]
    public function production_seeder_is_safe_and_env_driven()
    {
        $path = $this->basePath() . '/database/seeders/ProductionSeeder.php';
        $this->assertFileExists($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString('class ProductionSeeder', $content);
        $this->assertStringContainsString('AccessControlPermissionSeeder::class', $content);
        $this->assertStringContainsString('RoleSeeder::class', $content);
        $this->assertStringContainsString('PRODUCTION_ADMIN_EMAIL', $content);
        $this->assertStringContainsString('PRODUCTION_ADMIN_PASSWORD', $content);
        $this->assertStringContainsString("'super_admin'", $content);
        $this->assertStringContainsString('firstOrCreate', $content);

        // Must not run the default/dev seeders that create known accounts or test data.
        $this->assertStringNotContainsString('UserSeeder::class', $content);
        $this->assertStringNotContainsString('DemoDataSeeder::class', $content);
        $this->assertStringNotContainsString('MultiCompanyPayrollTestDataSeeder::class', $content);
        $this->assertStringNotContainsString('EssTestDataSeeder::class', $content);
        $this->assertStringNotContainsString('DatabaseSeeder::class', $content);
    }

    // =================================================================
    // composer.json + guards
    // =================================================================

    #[Test]
    public function composer_json_excludes_tests_from_optimized_classmap()
    {
        $raw = $this->read('composer.json');
        $json = json_decode($raw, true);

        $this->assertIsArray($json, 'composer.json must be valid JSON');

        $excluded = $json['autoload']['exclude-from-classmap'] ?? [];

        $this->assertContains('/tests/', $excluded);
        $this->assertContains('/app/Modules/*/Tests/', $excluded);
    }

    #[Test]
    public function pool_auto_seed_is_skipped_when_database_prefix_is_set()
    {
        $content = $this->read('database/migrations/2026_12_19_114731_seed_database_pool.php');

        $this->assertStringContainsString("config('tenancy.database_prefix'", $content);
        $this->assertStringContainsString('return;', $content);

        // The prefix guard must run before the seeded names list.
        $guardPos = strpos($content, "config('tenancy.database_prefix'");
        $dataPos = strpos($content, '$databases = [');

        $this->assertNotFalse($guardPos);
        $this->assertNotFalse($dataPos);
        $this->assertLessThan($dataPos, $guardPos);
    }

    #[Test]
    public function demo_reset_is_guarded_when_demo_is_disabled()
    {
        $console = $this->read('routes/console.php');
        $job = $this->read('app/Jobs/ResetDemoDatabase.php');

        $this->assertStringContainsString("if (config('tenancy.demo_subdomain') && config('tenancy.demo_database'))", $console);
        $this->assertStringContainsString('ResetDemoDatabase', $console);
        $this->assertStringContainsString('->weekly()', $console);

        $this->assertStringContainsString("if (! config('tenancy.demo_subdomain') || ! \$database)", $job);
        $this->assertStringContainsString('demo environment is disabled', $job);
        $this->assertStringContainsString('dropAllTables', $job);
    }

    #[Test]
    public function env_example_documents_tenancy_and_production_seeder_keys()
    {
        $env = $this->read('.env.example');

        $this->assertStringContainsString('TENANCY_APP_DOMAIN=', $env);
        $this->assertStringContainsString('TENANCY_DATABASE_PREFIX=', $env);
        $this->assertStringContainsString('PRODUCTION_ADMIN_EMAIL=', $env);
    }

    #[Test]
    public function cpanel_yml_guards_against_wrong_env_on_staging()
    {
        $yml = $this->read('.cpanel.yml');
        $stagingEnv = $this->read('deploy/env.staging.example');

        // Deploy must fail fast if staging .env has production/wrong tenancy values.
        $this->assertStringContainsString('ENV_APP_DOMAIN=', $yml);
        $this->assertStringContainsString('staging .env TENANCY_APP_DOMAIN=', $yml);
        $this->assertStringContainsString('staging .env has APP_ENV=production', $yml);
        $this->assertStringContainsString('deploy/env.staging.example', $yml);
        $this->assertStringContainsString('TENANCY_DEMO_DATABASE', $yml);

        // Staging template: staging host must be central, demo disabled.
        $this->assertStringContainsString('APP_ENV=staging', $stagingEnv);
        $this->assertStringContainsString('APP_URL=https://staging.widelyhr.com', $stagingEnv);
        $this->assertStringContainsString('TENANCY_APP_DOMAIN=staging.widelyhr.com', $stagingEnv);
        $this->assertStringContainsString('TENANCY_CENTRAL_DOMAINS="staging.widelyhr.com"', $stagingEnv);
        $this->assertMatchesRegularExpression('/^TENANCY_DEMO_SUBDOMAIN=$/m', $stagingEnv);
        $this->assertMatchesRegularExpression('/^TENANCY_DEMO_DATABASE=$/m', $stagingEnv);
        $this->assertStringContainsString('Do NOT copy the repository root .env.example', $stagingEnv);
    }

    #[Test]
    public function cpanel_yml_warns_when_staging_env_enables_the_demo()
    {
        $yml = $this->read('.cpanel.yml');

        // Both keys must be flagged: routes/console.php registers the weekly
        // ResetDemoDatabase job only when BOTH are non-empty, so a .env that
        // sets only the subdomain still needs a warning.
        $this->assertStringContainsString("grep -Eq '^TENANCY_DEMO_DATABASE=.+'", $yml);
        $this->assertStringContainsString("grep -Eq '^TENANCY_DEMO_SUBDOMAIN=.+'", $yml);
        $this->assertStringContainsString('staging .env sets TENANCY_DEMO_SUBDOMAIN', $yml);
    }

    #[Test]
    public function cpanel_yml_mail_alignment_accepts_a_parent_domain()
    {
        $yml = $this->read('.cpanel.yml');

        // Staging serves from staging.widelyhr.com but sends mail as
        // noreply@widelyhr.com. Comparing the app domain against the mail
        // domain (instead of the reverse) treats that as aligned, so the
        // deliverability warning is not raised for a legitimate setup.
        $this->assertStringContainsString('MAIL_DOMAIN="${ENV_MAIL_FROM#*@}"', $yml);
        $this->assertStringContainsString('case "$ENV_APP_DOMAIN" in', $yml);
        $this->assertStringContainsString('"$MAIL_DOMAIN"|*".$MAIL_DOMAIN") ;;', $yml);
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    private function read(string $relativePath): string
    {
        $path = $this->basePath() . '/' . $relativePath;
        $this->assertFileExists($path);

        return file_get_contents($path);
    }
}
