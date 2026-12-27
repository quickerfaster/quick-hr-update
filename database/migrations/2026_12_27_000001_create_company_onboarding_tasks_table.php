<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Persistent per-company "Getting Started" checklist state.
 *
 * Task definitions live in config/onboarding.php; this table only stores each
 * task's status (pending / completed / skipped) per company so the admin can
 * skip steps and resume later.
 *
 * Onboarding is tenant-level, keyed by company_id, and written through the
 * CENTRAL connection (mirroring companies.onboarding_completed), so the state
 * is available regardless of which tenant database the request is routed to.
 * The migration is also run on tenant databases (ProvisionAccount runs every
 * registered migration path), so the table exists everywhere migrations run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('company_onboarding_tasks')) {
            return;
        }

        Schema::create('company_onboarding_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('task_key', 100);
            $table->string('status', 20)->default('pending');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('skipped_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'task_key']);
            $table->index('company_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_onboarding_tasks');
    }
};
