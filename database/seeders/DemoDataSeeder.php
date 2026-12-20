<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds the shared demo database (client_demo) with realistic data.
 *
 * Used by ResetDemoDatabase (weekly scheduled job) and can also be run
 * manually: php artisan db:seed --class=DemoDataSeeder
 *
 * The demo database is a permanent fixture — it is NOT in the
 * database_pool table. demo.widelyhr.com routes to it via ResolveTenant.
 *
 * Demo credentials: demo@widelyhr.com / demo123
 *
 * All inserts use the 'client' connection directly (raw queries) to
 * avoid CompanyScope/session interference when running inside a queue
 * job where no session exists.
 */
class DemoDataSeeder extends Seeder
{
    /**
     * Run the seeder on the demo (client) database.
     */
    public function run(): void
    {
        $this->configureClientConnection();

        $db = DB::connection('client');
        $now = now();

        // ── 1. Company ──────────────────────────────────────────────
        $companyId = $db->table('companies')->insertGetId([
            'name' => 'Demo Company',
            'code' => 'DEMO',
            'subdomain' => config('tenancy.demo_subdomain', 'demo'),
            'email' => 'demo@widelyhr.com',
            'phone' => '+234 801 234 5678',
            'website' => 'https://widelyhr.com',
            'address' => '14 Adeola Odeku Street, Victoria Island',
            'city' => 'Lagos',
            'state_code' => 'LA',
            'country_code' => 'NG',
            'currency_code' => 'NGN',
            'timezone' => 'Africa/Lagos',
            'is_active' => true,
            'status' => 'active',
            'level' => 'division',
            'database_name' => config('tenancy.demo_database', 'client_demo'),
            'is_placeholder' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // ── 2. Demo admin user ─────────────────────────────────────
        $userId = $db->table('users')->insertGetId([
            'name' => 'Demo Admin',
            'email' => 'demo@widelyhr.com',
            'password' => Hash::make('demo123'),
            'email_verified_at' => $now,
            'status' => 'active',
            'company_id' => $companyId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // ── 3. company_admin role + assignment ─────────────────────
        // Tenant DBs only get platform roles from seed_platform_staff_roles,
        // so create company_admin here (idempotent) and give it every
        // permission that exists in the demo DB — the demo user should
        // never hit a permission wall while exploring the product.
        $role = $db->table('roles')->where('name', 'company_admin')->first();

        if (!$role) {
            $roleId = $db->table('roles')->insertGetId([
                'name' => 'company_admin',
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $roleId = $role->id;
        }

        $permissionIds = $db->table('permissions')->pluck('id')->all();
        $existingRolePerms = $db->table('role_has_permissions')
            ->where('role_id', $roleId)
            ->pluck('permission_id')
            ->all();

        foreach ($permissionIds as $permissionId) {
            if (!in_array($permissionId, $existingRolePerms, true)) {
                $db->table('role_has_permissions')->insert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }

        $db->table('model_has_roles')->updateOrInsert(
            [
                'role_id' => $roleId,
                'model_type' => 'App\Models\User',
                'model_id' => $userId,
            ],
            [
                'role_id' => $roleId,
                'model_type' => 'App\Models\User',
                'model_id' => $userId,
            ],
        );

        // ── 4. Departments ─────────────────────────────────────────
        $departments = [
            ['Engineering', 'ENG'],
            ['Sales', 'SAL'],
            ['Finance', 'FIN'],
            ['Human Resources', 'HR'],
            ['Operations', 'OPS'],
            ['Customer Support', 'SUP'],
        ];

        $departmentIds = [];

        foreach ($departments as [$name, $code]) {
            $departmentIds[$code] = $db->table('departments')->insertGetId([
                'name' => $name,
                'code' => $code,
                'company_id' => $companyId,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // ── 5. Employees ───────────────────────────────────────────
        $employees = [
            ['Adebayo', 'Okafor', 'ENG', 'Engineering Manager'],
            ['Chiamaka', 'Eze', 'ENG', 'Backend Engineer'],
            ['Tunde', 'Balogun', 'ENG', 'Frontend Engineer'],
            ['Ngozi', 'Umeh', 'ENG', 'QA Engineer'],
            ['Emeka', 'Nwosu', 'SAL', 'Sales Manager'],
            ['Funke', 'Adeyemi', 'SAL', 'Account Executive'],
            ['Ibrahim', 'Musa', 'SAL', 'Account Executive'],
            ['Blessing', 'Okon', 'FIN', 'Finance Manager'],
            ['Segun', 'Afolabi', 'FIN', 'Accountant'],
            ['Amina', 'Bello', 'HR', 'HR Manager'],
            ['Kelechi', 'Obi', 'HR', 'HR Officer'],
            ['Yemi', 'Alade', 'OPS', 'Operations Manager'],
            ['Sade', 'Akinwale', 'OPS', 'Logistics Officer'],
            ['Chinedu', 'Egbuna', 'SUP', 'Support Lead'],
            ['Halima', 'Sani', 'SUP', 'Support Specialist'],
        ];

        $employeeIds = [];

        foreach ($employees as $i => [$first, $last, $deptCode, $title]) {
            $number = 'EMP-' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT);
            $email = strtolower($first . '.' . $last) . '@democompany.ng';
            $hireDate = now()->subMonths(24 - ($i % 20))->startOfMonth()->addDays($i * 2);

            $employeeIds[] = $db->table('employees')->insertGetId([
                'employee_number' => $number,
                'first_name' => $first,
                'last_name' => $last,
                'email' => $email,
                'phone' => '+234 80' . str_pad((string) (10000000 + $i * 137), 8, '0', STR_PAD_LEFT),
                'company_id' => $companyId,
                'hire_date' => $hireDate->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // ── 6. Attendance (last 30 days, weekdays only) ────────────
        // Deterministic pattern: most days present, some late, some absent.
        $attendanceRows = [];

        for ($d = 30; $d >= 1; $d--) {
            $date = now()->subDays($d);

            if ($date->isWeekend()) {
                continue;
            }

            foreach ($employeeIds as $i => $employeeId) {
                $pattern = ($i + $d) % 20;

                if ($pattern === 0) {
                    // Absent (unexplained)
                    $attendanceRows[] = [
                        'company_id' => $companyId,
                        'employee_id' => $employeeId,
                        'date' => $date->toDateString(),
                        'status' => 'absent',
                        'net_hours' => 0,
                        'regular_hours' => 0,
                        'overtime_hours' => 0,
                        'double_time_hours' => 0,
                        'absence_type' => 'unexplained',
                        'minutes_late' => null,
                        'is_paid_absence' => false,
                        'is_approved' => true,
                        'needs_review' => false,
                        'is_unplanned' => true,
                        'calculation_method' => 'auto',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                } elseif ($pattern === 1 || $pattern === 2) {
                    // Late
                    $attendanceRows[] = [
                        'company_id' => $companyId,
                        'employee_id' => $employeeId,
                        'date' => $date->toDateString(),
                        'status' => 'late',
                        'net_hours' => 7.5,
                        'regular_hours' => 7.5,
                        'overtime_hours' => 0,
                        'double_time_hours' => 0,
                        'absence_type' => null,
                        'minutes_late' => 15 + (($i + $d) % 4) * 10,
                        'is_paid_absence' => true,
                        'is_approved' => true,
                        'needs_review' => false,
                        'is_unplanned' => false,
                        'calculation_method' => 'auto',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                } else {
                    // Present
                    $attendanceRows[] = [
                        'company_id' => $companyId,
                        'employee_id' => $employeeId,
                        'date' => $date->toDateString(),
                        'status' => 'present',
                        'net_hours' => 8,
                        'regular_hours' => 8,
                        'overtime_hours' => 0,
                        'double_time_hours' => 0,
                        'absence_type' => null,
                        'minutes_late' => null,
                        'is_paid_absence' => true,
                        'is_approved' => true,
                        'needs_review' => false,
                        'is_unplanned' => false,
                        'calculation_method' => 'auto',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        foreach (array_chunk($attendanceRows, 200) as $chunk) {
            $db->table('attendances')->insert($chunk);
        }

        // ── 7. Leave types + requests ──────────────────────────────
        $leaveTypes = [
            ['Annual Leave', 'ANL', 'Paid annual vacation leave', 20],
            ['Sick Leave', 'SIC', 'Paid sick leave with medical certificate', 10],
            ['Casual Leave', 'CAS', 'Short-notice personal leave', 5],
        ];

        $leaveTypeIds = [];

        foreach ($leaveTypes as [$name, $code, $description, $maxDays]) {
            $leaveTypeIds[$code] = $db->table('leave_types')->insertGetId([
                'company_id' => $companyId,
                'name' => $name,
                'code' => $code,
                'description' => $description,
                'deducts_from_balance' => true,
                'requires_approval' => true,
                'is_paid' => true,
                'max_days_per_request' => $maxDays,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $leaveRequests = [
            // [employeeIndex, typeCode, daysAgoStart, lengthDays, reason]
            [0, 'ANL', 20, 5, 'Family vacation'],
            [4, 'ANL', 12, 3, 'Personal trip'],
            [9, 'SIC', 8, 2, 'Medical appointment'],
            [13, 'CAS', 5, 1, 'Personal errand'],
        ];

        foreach ($leaveRequests as [$empIndex, $typeCode, $daysAgo, $length, $reason]) {
            $start = now()->subDays($daysAgo);
            $end = $start->copy()->addDays($length - 1);

            $db->table('leave_requests')->insert([
                'company_id' => $companyId,
                'employee_id' => $employeeIds[$empIndex],
                'leave_type_id' => $leaveTypeIds[$typeCode],
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'is_half_day' => false,
                'reason' => $reason,
                'status' => 'Approved',
                'approved_by' => $userId,
                'approved_at' => $now,
                'attendance_synced' => true,
                'workdays_count' => $length,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // ── 8. Payroll run + payslips (last month) ─────────────────
        $periodStart = now()->startOfMonth()->subMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        $totalGross = 0;
        $totalDeductions = 0;
        $totalTaxes = 0;

        $payslips = [];

        foreach ($employeeIds as $i => $employeeId) {
            $baseSalary = 250000 + ($i * 75000); // ₦250K – ₦1.3M
            $pension = round($baseSalary * 0.08, 2); // 8% employee pension
            $tax = round(max(0, ($baseSalary - 300000) * 0.07), 2); // simplified PAYE
            $gross = $baseSalary;
            $deductions = $pension;
            $net = $gross - $deductions - $tax;

            $totalGross += $gross;
            $totalDeductions += $deductions;
            $totalTaxes += $tax;

            $payslips[] = [
                'company_id' => $companyId,
                'payslip_number' => 'PS-' . $periodStart->format('Ym') . '-' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'employee_id' => $employeeId,
                'base_salary' => $baseSalary,
                'gross_pay' => $gross,
                'total_deductions' => $deductions,
                'total_taxes' => $tax,
                'net_pay' => $net,
                'currency_code' => 'NGN',
                'pension_employee' => $pension,
                'income_tax' => $tax,
                'payment_status' => 'paid',
                'paid_at' => $periodEnd->copy()->addDays(2),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $runId = $db->table('payroll_runs')->insertGetId([
            'company_id' => $companyId,
            'title' => 'Payroll — ' . $periodStart->format('F Y'),
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
            'status' => 'completed',
            'calculation_status' => 'completed',
            'total_gross_pay' => $totalGross,
            'total_deductions' => $totalDeductions,
            'total_taxes' => $totalTaxes,
            'total_cash_required' => $totalGross - $totalDeductions - $totalTaxes,
            'base_currency' => 'NGN',
            'payment_date' => $periodEnd->copy()->addDays(2)->toDateString(),
            'reconciliation_status' => 'reconciled',
            'total_employees' => count($employeeIds),
            'processed_employees' => count($employeeIds),
            'processed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ($payslips as $payslip) {
            $payslip['payroll_run_id'] = $runId;
            $db->table('payroll_payslips')->insert($payslip);
        }

        // ── 9. Multi-company group (optional) ──────────────────────
        // Seeds a parent + two subsidiaries plus a second, company-scoped
        // demo login, so the company switcher and per-company isolation can
        // be demonstrated. Toggle with TENANCY_DEMO_MULTI_COMPANY=false.
        if (config('tenancy.demo_multi_company', true)) {
            $this->seedSubsidiaries($db, $companyId, $now);
            $this->createScopedDemoManager($db, $companyId, $now);
        }
    }

    /**
     * Seed two subsidiary companies (light data) under the demo parent.
     */
    protected function seedSubsidiaries($db, int $parentId, $now): void
    {
        $subsidiaries = [
            [
                'name' => 'Demo Foods (Lagos)', 'code' => 'DEMO-FOODS',
                'address' => 'Plot 5, Oba Akran Avenue, Ikeja', 'city' => 'Lagos', 'state' => 'LA',
                'departments' => [['Production', 'PRD'], ['Sales', 'SAL'], ['Quality Assurance', 'QAS']],
                'employees' => [
                    ['Bola', 'Ade', 'Production Supervisor'],
                    ['Ifeoma', 'Nnamdi', 'Sales Executive'],
                    ['Musa', 'Danjuma', 'QA Officer'],
                ],
            ],
            [
                'name' => 'Demo Logistics (Abuja)', 'code' => 'DEMO-LOGI',
                'address' => '12 Aminu Kano Crescent, Wuse II', 'city' => 'Abuja', 'state' => 'FC',
                'departments' => [['Operations', 'OPS'], ['Fleet', 'FLT'], ['Dispatch', 'DSP']],
                'employees' => [
                    ['Grace', 'Peter', 'Operations Lead'],
                    ['Sani', 'Aliyu', 'Fleet Coordinator'],
                    ['Ada', 'Nwankwo', 'Dispatch Officer'],
                ],
            ],
        ];

        foreach ($subsidiaries as $sub) {
            $subCompanyId = $db->table('companies')->insertGetId([
                'name' => $sub['name'],
                'code' => $sub['code'],
                'subdomain' => null,
                'address' => $sub['address'],
                'city' => $sub['city'],
                'state_code' => $sub['state'],
                'country_code' => 'NG',
                'currency_code' => 'NGN',
                'timezone' => 'Africa/Lagos',
                'is_active' => true,
                'status' => 'active',
                'level' => 'division',
                'parent_company_id' => $parentId,
                'database_name' => config('tenancy.demo_database', 'client_demo'),
                'is_placeholder' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($sub['departments'] as [$dName, $dCode]) {
                $db->table('departments')->insert([
                    'name' => $dName,
                    'code' => $dCode,
                    'company_id' => $subCompanyId,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($sub['employees'] as $i => [$first, $last, $title]) {
                $db->table('employees')->insert([
                    'employee_number' => $sub['code'] . '-' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                    'first_name' => $first,
                    'last_name' => $last,
                    'email' => strtolower($first . '.' . $last) . '@demogroup.ng',
                    'company_id' => $subCompanyId,
                    'hire_date' => now()->subMonths(12 - ($i % 10))->startOfMonth()->addDays($i * 3)->toDateString(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * Create a second demo login scoped to a SINGLE company.
     *
     * Uses hr_manager (NOT a bypass role), so CompanyScope actually filters —
     * this is what demonstrates per-company isolation (vs the company_admin
     * demo user, which sees all companies). The employee record is what makes
     * the CompanyProvider resolve this user to the parent company.
     */
    protected function createScopedDemoManager($db, int $companyId, $now): void
    {
        $userId = $db->table('users')->insertGetId([
            'name' => 'Demo HR Manager',
            'email' => 'demo.manager@widelyhr.com',
            'password' => Hash::make('demo123'),
            'email_verified_at' => $now,
            'status' => 'active',
            'company_id' => $companyId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $role = $db->table('roles')->where('name', 'hr_manager')->first();
        $roleId = $role ? $role->id : $db->table('roles')->insertGetId([
            'name' => 'hr_manager',
            'guard_name' => 'web',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Grant every permission EXCEPT view_all_companies, so the manager
        // can explore the product but remains scoped to their company.
        $existing = $db->table('role_has_permissions')->where('role_id', $roleId)->pluck('permission_id')->all();
        $permissions = $db->table('permissions')
            ->where('name', '!=', 'view_all_companies')
            ->pluck('id');

        foreach ($permissions as $pid) {
            if (!in_array($pid, $existing, true)) {
                $db->table('role_has_permissions')->insert([
                    'permission_id' => $pid,
                    'role_id' => $roleId,
                ]);
            }
        }

        $db->table('model_has_roles')->insertOrIgnore([
            'role_id' => $roleId,
            'model_type' => 'App\Models\User',
            'model_id' => $userId,
        ]);

        $db->table('employees')->insert([
            'employee_number' => 'MGR-001',
            'first_name' => 'Demo',
            'last_name' => 'Manager',
            'email' => 'demo.manager@widelyhr.com',
            'company_id' => $companyId,
            'user_id' => $userId,
            'hire_date' => now()->subMonths(6)->startOfMonth()->toDateString(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Point the 'client' connection at the demo database.
     *
     * Idempotent — safe to call when the connection is already
     * configured (e.g., by ResetDemoDatabase before migrations).
     */
    protected function configureClientConnection(): void
    {
        config(['database.connections.client' => [
            'driver' => 'mysql',
            'host' => config('database.connections.mysql.host'),
            'port' => config('database.connections.mysql.port'),
            'database' => config('tenancy.demo_database', 'client_demo'),
            'username' => config('database.connections.mysql.username'),
            'password' => config('database.connections.mysql.password'),
        ]]);

        DB::purge('client');
    }
}
