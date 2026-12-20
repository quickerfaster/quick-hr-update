<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds `converted_from_id` to signup_requests.
 *
 * When a demo request is converted into a signup, the new signup points
 * back at the original demo request. This:
 *   - preserves the audit trail (demo → converted → signup)
 *   - lets ProvisionAccount distinguish admin-provisioned (converted)
 *     accounts from self-service trial signups, so the welcome email can
 *     send a "set your password" link instead of assuming the user chose
 *     their own password.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signup_requests', function (Blueprint $table) {
            $table->foreignId('converted_from_id')
                ->nullable()
                ->after('source')
                ->constrained('signup_requests')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('signup_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('converted_from_id');
        });
    }
};
