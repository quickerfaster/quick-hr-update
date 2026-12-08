<?php

/**
 * Employee Self-Service (ESS) Configuration
 *
 * Controls which users are treated as ESS-only (redirected from admin views)
 * vs. management users who retain full admin access.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Management Roles
    |--------------------------------------------------------------------------
    |
    | Users who have ANY of these roles (in addition to or instead of
    | 'employee') will NOT be redirected to ESS views. They retain full
    | access to admin attendance, clock events, leave requests, etc.
    |
    | Add or remove roles here as your organization's hierarchy evolves.
    |
    */
    'management_roles' => [
        'admin',
        'super_admin',
        'hr_manager',
        'company_admin',
        'hr_officer',
        'manager',
        'supervisor',
        'payroll_officer',
        'accountant',
        'recruiter',
    ],

];
