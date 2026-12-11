<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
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
                'sort_order' => 1,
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
                'sort_order' => 2,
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
                'sort_order' => 3,
            ],
        ];

        foreach ($plans as $plan) {
            Plan::updateOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}
