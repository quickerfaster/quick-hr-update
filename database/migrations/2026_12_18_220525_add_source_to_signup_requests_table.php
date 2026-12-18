<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add source column to distinguish signup origins:
     *   - 'signup'  : self-service free trial (existing SignupWizard)
     *   - 'demo'    : "Request a Demo" form (mid-market / enterprise)
     *   - 'manual'  : admin-created or backfilled requests
     */
    public function up(): void
    {
        Schema::table('signup_requests', function (Blueprint $table) {
            $table->string('source')->default('signup')->after('status');
            $table->string('employee_count')->nullable()->after('company_phone');
        });
    }

    public function down(): void
    {
        Schema::table('signup_requests', function (Blueprint $table) {
            $table->dropColumn(['source', 'employee_count']);
        });
    }
};
