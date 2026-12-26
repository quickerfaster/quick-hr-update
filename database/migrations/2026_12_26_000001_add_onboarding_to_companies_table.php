<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds first-login onboarding state to the companies table.
 *
 * The tenant's primary company is registered in the CENTRAL database (created
 * by ProvisionAccount), so this flag is the authoritative "has this tenant
 * completed first-run setup?" marker. The migration is also run on tenant
 * databases (ProvisionAccount runs all registered migration paths), so the
 * column exists everywhere the companies table does.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('companies') && ! Schema::hasColumn('companies', 'onboarding_completed')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->boolean('onboarding_completed')->default(false)->after('is_placeholder');
                $table->timestamp('onboarding_completed_at')->nullable()->after('onboarding_completed');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('companies') && Schema::hasColumn('companies', 'onboarding_completed')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->dropColumn(['onboarding_completed', 'onboarding_completed_at']);
            });
        }
    }
};
