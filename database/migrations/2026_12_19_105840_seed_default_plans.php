<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Idempotently seeds the 3 default pricing plans.
 *
 * Runs as part of `php artisan migrate` so no CLI access is needed.
 * Safe to run multiple times — uses updateOrInsert.
 *
 * This migration exists because:
 *   1. The PlanSeeder requires CLI access (php artisan db:seed)
 *   2. The PlanSeeder's data arrays were missing `is_active => true`
 *   3. Plans without is_active=true are hidden by the active() scope
 *   4. On cPanel deployments, only `php artisan migrate --force` runs
 */
return new class extends Migration
{
    public function up(): void
    {
        $plans = [
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'description' => 'Essential HR tools for small teams.',
                'price_monthly' => 0,
                'price_yearly' => 0,
                'price_per_employee' => 500,
                'min_employees' => 10,
                'features' => json_encode([
                    'Time & Attendance',
                    'Leave Management',
                    'Employee Self-Service',
                    'Web Clock-In/Out',
                    '1 Company',
                    'Email Support',
                ]),
                'max_companies' => 1,
                'max_employees' => 0,
                'has_payroll' => false,
                'has_biometric' => false,
                'has_kiosk' => false,
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Professional',
                'slug' => 'professional',
                'description' => 'Full HR suite with payroll & biometrics.',
                'price_monthly' => 0,
                'price_yearly' => 0,
                'price_per_employee' => 1000,
                'min_employees' => 10,
                'features' => json_encode([
                    'Everything in Starter',
                    'Payroll Processing',
                    'Biometric Device Integration',
                    'Kiosk & Clock Apps',
                    'Up to 5 Companies',
                    'Priority Support',
                ]),
                'max_companies' => 5,
                'max_employees' => 0,
                'has_payroll' => true,
                'has_biometric' => true,
                'has_kiosk' => true,
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'description' => 'Custom solutions for large organizations.',
                'price_monthly' => 0,
                'price_yearly' => 0,
                'price_per_employee' => 0,
                'min_employees' => 1,
                'features' => json_encode([
                    'Everything in Professional',
                    'Unlimited Companies',
                    'Custom Integrations',
                    'Dedicated Account Manager',
                    'On-Premise Option',
                    'SLA Guarantee',
                ]),
                'max_companies' => 999,
                'max_employees' => 0,
                'has_payroll' => true,
                'has_biometric' => true,
                'has_kiosk' => true,
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        foreach ($plans as $plan) {
            DB::table('plans')->updateOrInsert(
                ['slug' => $plan['slug']],
                $plan,
            );
        }
    }

    public function down(): void
    {
        // Intentionally empty — don't delete plans on rollback
    }
};
