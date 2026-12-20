<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Demo Notification Roles
    |--------------------------------------------------------------------------
    | Roles that receive notifications when a prospect submits a demo
    | request via /demo. Defaults to super_admin + platform_admin.
    */
    'demo_notification_roles' => ['super_admin', 'platform_admin'],

    /*
    |--------------------------------------------------------------------------
    | Refund Approval Threshold
    |--------------------------------------------------------------------------
    | Maximum refund amount (in Naira) that billing_admin can process
    | without super_admin approval. Above this threshold, dual approval
    | is required.
    */
    'refund_approval_threshold' => env('REFUND_APPROVAL_THRESHOLD', 100000),

    /*
    |--------------------------------------------------------------------------
    | Central Domains
    |--------------------------------------------------------------------------
    |
    | These domains use the main (central) database. Requests to these domains
    | will NOT trigger the ResolveTenant middleware's database switch or company
    | context resolution.
    |
    | Production domains should be configured via environment variables:
    |   TENANCY_CENTRAL_DOMAINS="widelyhr.com,www.widelyhr.com,app.example.com"
    |
    | Localhost and IP addresses are always treated as central domains
    | and do not need to be listed here.
    |
    */
    'central_domains' => array_filter(explode(',', env('TENANCY_CENTRAL_DOMAINS', ''))),

    /*
    |--------------------------------------------------------------------------
    | Shared Demo Environment
    |--------------------------------------------------------------------------
    |
    | The shared demo subdomain and its pre-seeded database. Requests to
    | demo.widelyhr.com are routed directly to this database by
    | ResolveTenant — no company lookup needed.
    |
    | IMPORTANT: The demo database is a permanent fixture. It must NOT be
    | added to the database_pool table, or a signup could consume it.
    |
    */
    'demo_subdomain' => env('TENANCY_DEMO_SUBDOMAIN', 'demo'),
    'demo_database' => env('TENANCY_DEMO_DATABASE', 'client_demo'),

    /*
    |--------------------------------------------------------------------------
    | Application Domain
    |--------------------------------------------------------------------------
    |
    | Base domain used to build tenant URLs (portal links, password-set
    | links) in emails sent from queue jobs, where no request host exists.
    | e.g. a tenant with subdomain "acme" → acme.{app_domain}
    |
    */
    'app_domain' => env('TENANCY_APP_DOMAIN', 'widelyhr.com'),

];
