<?php

/**
 * My Portal Dashboard — Employee Self-Service
 *
 * The landing page for employees and managers. Aggregates personal
 * stats, quick actions, recent activity, and key HR information
 * scoped to the authenticated user's employee record.
 *
 * Phase 1: Foundation — profile header, stat cards, action cards,
 * activity feed, and quick actions widget.
 * Phase 2+: Real data sources, interactive clock in/out, team widget.
 */

return [
    'title'       => 'My Portal',
    'description' => 'Your personal HR dashboard — leave, attendance, payslips, and quick actions at a glance.',
    'widgets'     => [
        /*
         * ─── Row 1: Profile Header ───────────────────────────────
         * Shows the employee's photo, full name, department, and
         * employee ID. The ProfileHeaderWidgetProcessor expects
         * photo_url, full_name, record_number, and optional fields.
         *
         * TODO Phase 2: Resolve employee from auth()->user() and
         * populate photo_url, full_name, record_number, and fields
         * dynamically via the Dashboard component's $parameters.
         */
        [
            'type'          => 'profile_header',
            'title'         => 'Welcome back',
            'photo_url'     => '{{ employee_photo_url }}',
            'full_name'     => '{{ employee_full_name }}',
            'record_number' => '{{ employee_number }}',
            'color'         => 'primary',
            'fields'        => [
                [
                    'label' => 'Department',
                    'value' => '{{ employee_department }}',
                    'icon'  => 'fas fa-sitemap',
                ],
                [
                    'label' => 'Position',
                    'value' => '{{ employee_position }}',
                    'icon'  => 'fas fa-briefcase',
                ],
                [
                    'label' => 'Manager',
                    'value' => '{{ employee_manager }}',
                    'icon'  => 'fas fa-user-tie',
                ],
                [
                    'label' => 'Hire Date',
                    'value' => '{{ employee_hire_date }}',
                    'icon'  => 'fas fa-calendar-check',
                ],
            ],
            'width'         => 12,
        ],

        /*
         * ─── Row 2: Stat Cards ───────────────────────────────────
         * Four key metrics for the employee. Phase 1 uses placeholder
         * values or simple queries. Phase 2 will wire up real data.
         */
        [
            'type'         => 'stat',
            'title'        => 'Leave Balance',
            'size'         => 'col-12',
            'model'        => 'App\\Modules\\Leave\\Models\\LeaveBalance',
            'icon'         => 'fas fa-umbrella-beach',
            'aggregate'    => 'sum',
            'field'        => 'balance',
            'conditions'   => [
                ['employee_id', '=', '{{ employee_id }}'],
            ],
            'width'        => 3,
        ],
        [
            'type'         => 'stat',
            'title'        => 'Hours This Week',
            'size'         => 'col-12',
            'model'        => 'App\\Modules\\Attendance\\Models\\Attendance',
            'icon'         => 'fas fa-clock',
            'aggregate'    => 'sum',
            'field'        => 'net_hours',
            'conditions'   => [
                ['employee.employee_number', '=', '{{ employee_number }}'],
                ['date', '>=', 'monday this week'],
                ['date', '<=', 'sunday this week'],
            ],
            'width'        => 3,
        ],
        [
            'type'         => 'stat',
            'title'        => 'Pending Approvals',
            'size'         => 'col-12',
            'model'        => 'App\\Modules\\Leave\\Models\\LeaveRequest',
            'icon'         => 'fas fa-hourglass-half',
            'aggregate'    => 'count',
            'conditions'   => [
                ['employee_id', '=', '{{ employee_id }}'],
                ['status', '=', 'Pending'],
            ],
            'width'        => 3,
        ],
        [
            // TODO Phase 2: Replace with real holiday query from Holiday module
            'type'         => 'stat',
            'title'        => 'Upcoming Holidays',
            'size'         => 'col-12',
            'icon'         => 'fas fa-calendar-star',
            'custom_value' => '—',
            'width'        => 3,
        ],

        /*
         * ─── Row 3: Quick-Action Cards ───────────────────────────
         * Four prominent action cards for the most common employee
         * self-service tasks.
         */
        [
            'type'        => 'action_card',
            'title'       => 'Request Leave',
            'icon'        => 'fas fa-calendar-plus',
            'color'       => 'primary',
            'description' => 'Submit a new leave request',
            'actions'     => [
                [
                    'label'  => 'Request',
                    'event'  => 'openDrawer',
                    'params' => [
                        'component' => 'qf.wizard',
                        'params'    => [
                            'configKey'  => 'leave.wizards.employee_self_service',
                            'presetData' => [
                                'employee_id' => '{{ employee_id }}',
                            ],
                        ],
                        'title'     => 'Request Leave',
                    ],
                    'style'  => 'primary',
                ],
            ],
            'width'       => 3,
        ],
        [
            'type'        => 'action_card',
            'title'       => 'Report Absence',
            'icon'        => 'fas fa-phone-alt',
            'color'       => 'warning',
            'description' => 'Notify your manager of an unplanned absence',
            'actions'     => [
                [
                    'label'  => 'Report',
                    'event'  => 'openDrawer',
                    'params' => [
                        'component' => 'qf.wizard',
                        'params'    => [
                            'configKey'  => 'attendance.wizards.absence_report',
                            'presetData' => [
                                'employee_id' => '{{ employee_id }}',
                            ],
                        ],
                        'title'     => 'Report Absence',
                    ],
                    'style'  => 'warning',
                ],
            ],
            'width'       => 3,
        ],
        // Clock In/Out is rendered inline in my-portal.blade.php
        // as <livewire:qf.clock-in-out :employee-id="$employee->id" />
        // This avoids the drawer parameter-passing issue where nested
        // params from action_card widgets don't reach the inner component.
        [
            'type'        => 'action_card',
            'title'       => 'View Payslip',
            'icon'        => 'fas fa-receipt',
            'color'       => 'info',
            'description' => 'See your latest payslip',
            'actions'     => [
                [
                    'label'  => 'View',
                    'event'  => 'navigate',
                    'params' => [
                        'url' => '/payroll/my-payslips',
                    ],
                    'style'  => 'info',
                ],
            ],
            'width'       => 3,
        ],
        [
            'type'        => 'action_card',
            'title'       => 'Update My Info',
            'icon'        => 'fas fa-user-edit',
            'color'       => 'warning',
            'description' => 'Edit your personal details',
            'actions'     => [
                [
                    'label'  => 'Edit',
                    'event'  => 'openDrawer',
                    'params' => [
                        'component' => 'qf.data-table-form',
                        'params'    => [
                            'configKey'  => 'hr.employee_self_service_edit',
                            'recordId'   => '{{ employee_id }}',
                            'inline'     => false,
                        ],
                        'title'     => 'Update My Info',
                    ],
                    'style'  => 'warning',
                ],
            ],
            'width'       => 3,
        ],

        /*
         * ─── Row 4: Quick Actions Widget ─────────────────────────
         * Top employee actions from the Cmd+K palette, rendered as
         * a dashboard widget. Actions are role-filtered by
         * ActionRegistry::authorizedFor() — employees only see
         * ESS actions (My Portal, Request Leave, Clock In/Out,
         * View Payslip, Update My Info, My Schedule, My Documents).
         *
         * NOTE: The activity_log widget was removed because it
         * showed unfiltered system-wide activity logs and linked
         * to /admin/activity-logs (admin-only). An ESS-scoped
         * "My Recent Activity" widget could be added in a future
         * phase using causer_id filtering.
         */
        [
            'type'     => 'quick_actions',
            'title'    => 'Quick Actions',
            'icon'     => 'fas fa-bolt',
            'color'    => 'warning',
            'limit'    => 5,
            'category' => 'Self Service',
            'width'    => 12,
        ],

        /*
         * ─── Row 5: Company Announcements ─────────────────────────
         * Shows active company announcements scoped to the current
         * company and user's role. Dismissible per announcement.
         */
        [
            'type'  => 'announcements',
            'title' => 'Company Announcements',
            'icon'  => 'fas fa-bullhorn',
            'color' => 'primary',
            'width' => 6,
            'limit' => 5,
        ],

        /*
         * ─── Row 5: Pulse Survey ──────────────────────────────────
         * Periodic employee satisfaction survey. Dismissible per user.
         * Responses stored in user_feedback table.
         */
        [
            'type'       => 'pulse_survey',
            'title'      => 'Quick Survey',
            'icon'       => 'fas fa-chart-bar',
            'color'      => 'primary',
            'width'      => 12,
            'survey_key' => 'ess_quarterly',
            'question'   => 'How satisfied are you with your work experience?',
            'options'    => [
                ['value' => 'very_dissatisfied', 'emoji' => '😞', 'label' => 'Very Dissatisfied'],
                ['value' => 'dissatisfied',     'emoji' => '😐', 'label' => 'Dissatisfied'],
                ['value' => 'satisfied',        'emoji' => '😊', 'label' => 'Satisfied'],
                ['value' => 'very_satisfied',   'emoji' => '😍', 'label' => 'Very Satisfied'],
            ],
        ],

        /*
         * ─── Row 5: Team Who's Out ────────────────────────────────
         * Shows team members on leave today. Queries approved
         * LeaveRequests scoped to the current company (via
         * HasCompanyScope) and filters to those whose leave
         * spans today (start_date <= today AND end_date >= today).
         */
        [
            'type'               => 'team_whos_out',
            'title'              => 'Team Who\'s Out',
            'icon'               => 'fas fa-users-slash',
            'color'              => 'warning',
            'date_range'         => 'today',
            'limit'              => 10,
            'width'              => 12,
            'model'              => 'App\\Modules\\Leave\\Models\\LeaveRequest',
            'conditions'         => [
                ['status', '=', 'Approved'],
            ],
            'date_field'         => 'start_date',
            'end_date_field'     => 'end_date',
            'status_field'       => 'status',
            'approved_status'    => 'Approved',
            'employee_relation'  => 'employee',
            'leave_type_relation'=> 'leaveType',
        ],
        /*
         * ─── Download Apps ─────────────────────────────────────
         */
        [
            'type'        => 'action_card',
            'title'       => 'Download Clock App',
            'description' => '1. Download & install the APK → 2. Open the app → 3. Tap the QR icon next to "Server URL" → 4. Scan the QR code below → 5. Login.',
            'icon'        => 'fas fa-mobile-alt',
            'width'       => 12,
            'actions'     => [
                [
                    'label' => 'Download for Android',
                    'url'   => '/downloads/widelyhr-clock-app.apk',
                    'icon'  => 'fas fa-download',
                    'style' => 'primary',
                ],
                [
                    'label' => 'Open QR Setup Page',
                    'url'   => '/clock-app-setup',
                    'icon'  => 'fas fa-qrcode',
                    'style' => 'outline-secondary',
                ],
            ],
        ],
    ],
    'roles'       => ['employee', 'manager'],
    'layout'      => [
        'columns' => 12,
        'gutter'  => 3,
    ],
];
