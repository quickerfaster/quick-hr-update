<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Persistent "Getting Started" Checklist
    |--------------------------------------------------------------------------
    |
    | Defines the client (tenant) onboarding checklist shown to a company_admin
    | on the admin dashboard. Progress is stored per company in the
    | company_onboarding_tasks table, so an admin can skip steps and resume
    | later — the checklist stays visible until every task is completed or
    | skipped.
    |
    | Each task definition supports:
    |
    |   title        Headline shown in the checklist.
    |   description  Supporting copy.
    |   icon         Font Awesome class.
    |   cta          Label for the link button.
    |   route        Named route the CTA links to (preferred).
    |   url          Fallback raw URL when no named route is available.
    |   order        Sort order (ascending).
    |   skippable    Whether the admin can defer the task ("Skip for now").
    |   detect       Auto-detection strategy used by
    |                App\Services\Onboarding\CompanyOnboardingChecklist:
    |                  company_profile — company has profile details filled in
    |                  structure       — a department or location exists
    |                  people          — an invitation or employee exists
    |                  policies        — a company policy exists
    |                  manual          — only completed explicitly
    |
    */

    'enabled' => env('ONBOARDING_CHECKLIST_ENABLED', true),

    'tasks' => [

        'company_profile' => [
            'title' => 'Complete your company profile',
            'description' => 'Add your address, contact details, currency and timezone.',
            'icon' => 'fas fa-building',
            'cta' => 'Open guided setup',
            'route' => 'onboarding.client',
            'order' => 10,
            'skippable' => true,
            'detect' => 'company_profile',
        ],

        'structure' => [
            'title' => 'Add departments & locations',
            'description' => 'Create the departments and office locations your team works in.',
            'icon' => 'fas fa-sitemap',
            'cta' => 'Manage structure',
            'route' => 'hr.departments',
            'order' => 20,
            'skippable' => true,
            'detect' => 'structure',
        ],

        'people' => [
            'title' => 'Invite or import employees',
            'description' => 'Bring your team onto WidelyHR so they can be managed.',
            'icon' => 'fas fa-user-plus',
            'cta' => 'Invite employees',
            'route' => 'hr.invitations',
            'order' => 30,
            'skippable' => true,
            'detect' => 'people',
        ],

        'policies' => [
            'title' => 'Set up your company policies',
            'description' => 'Publish the policies employees need to acknowledge.',
            'icon' => 'fas fa-file-shield',
            'cta' => 'Manage policies',
            'route' => 'hr.company-policies',
            'order' => 40,
            'skippable' => true,
            'detect' => 'policies',
        ],

        'first_win' => [
            'title' => 'Explore your HR dashboard',
            'description' => 'See your workforce at a glance — your workspace is ready.',
            'icon' => 'fas fa-rocket',
            'cta' => 'View HR dashboard',
            'route' => 'hr.dashboard',
            'order' => 50,
            'skippable' => false,
            'detect' => 'manual',
        ],

    ],

];
