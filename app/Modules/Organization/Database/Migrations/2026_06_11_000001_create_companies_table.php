<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the companies table in tenant databases.
 *
 * This migration was missing from the codebase — the companies table
 * existed in the main database but had no migration file. When
 * ProvisionAccount runs migrations on a new tenant database, the
 * companies table was never created, causing foreign key failures
 * in dependent tables (branches, departments, etc.).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 50)->nullable()->unique();
            $table->string('subdomain', 100)->nullable()->unique();
            $table->string('logo')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('website')->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state_code', 100)->nullable();
            $table->string('country_code', 100)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('tax_id', 100)->nullable();
            $table->string('registration_number', 100)->nullable();
            $table->string('currency_code', 3)->default('USD');
            $table->string('timezone', 50)->default('UTC');
            $table->string('date_format', 20)->default('Y-m-d');
            $table->boolean('is_active')->default(true);
            $table->string('status', 50)->default('active');
            $table->json('metadata')->nullable();
            $table->string('level')->default('division');
            $table->foreignId('parent_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('billing_email')->nullable();
            $table->string('billing_address_line_1')->nullable();
            $table->string('billing_address_line_2')->nullable();
            $table->string('billing_city')->nullable();
            $table->string('billing_state_code')->nullable();
            $table->string('billing_postal_code')->nullable();
            $table->string('billing_country_code')->nullable();
            $table->string('database_name')->nullable();
            $table->boolean('is_placeholder')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};