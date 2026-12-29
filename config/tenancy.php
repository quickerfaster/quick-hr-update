<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Lead Notification Recipients
    |--------------------------------------------------------------------------
    | Who is notified when a prospect starts a free trial (/signup) or
    | submits a demo request (/demo).
    |
    |   roles  — users holding any of these roles receive the notification
    |   emails — extra raw addresses (Sales/Marketing distribution lists),
    |            notified on demand without needing a user account
    |
    | Configure via environment:
    |   TENANCY_LEAD_NOTIFICATION_ROLES="super_admin,platform_admin,sales"
    |   TENANCY_LEAD_NOTIFICATION_EMAILS="sales@widelyhr.com,marketing@widelyhr.com"
    */
    'lead_notification_roles' => array_filter(explode(',', env(
        'TENANCY_LEAD_NOTIFICATION_ROLES',
        'super_admin,platform_admin'
    ))),

    'lead_notification_emails' => array_filter(explode(',', env(
        'TENANCY_LEAD_NOTIFICATION_EMAILS',
        ''
    ))),

    /*
    |--------------------------------------------------------------------------
    | Demo Notification Roles (legacy alias)
    |--------------------------------------------------------------------------
    | Kept for backward compatibility. Prefer lead_notification_roles.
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
    | Demo: Multi-Company Group
    |--------------------------------------------------------------------------
    | When true, the demo database is seeded as a small group — a parent
    | company plus two subsidiaries — plus a second, company-scoped demo
    | login, so the company switcher and per-company isolation can be shown.
    | Set TENANCY_DEMO_MULTI_COMPANY=false for a single-company demo.
    */
    'demo_multi_company' => env('TENANCY_DEMO_MULTI_COMPANY', true),

    /*
    |--------------------------------------------------------------------------
    | Demo Access Credentials
    |--------------------------------------------------------------------------
    | The shared demo login, delivered to prospects by the "Send Demo Access"
    | action on a demo request (NOT on the public form). The URL defaults to
    | https://{demo_subdomain}.{app_domain} unless TENANCY_DEMO_ACCESS_URL is set.
    */
    'demo_access_url' => env('TENANCY_DEMO_ACCESS_URL'),
    'demo_access_email' => env('TENANCY_DEMO_ACCESS_EMAIL', 'demo@widelyhr.com'),
    'demo_access_password' => env('TENANCY_DEMO_ACCESS_PASSWORD', 'demo123'),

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

    /*
    |--------------------------------------------------------------------------
    | Tenant Database Name Prefix (cPanel)
    |--------------------------------------------------------------------------
    |
    | cPanel shared hosting forces an account prefix on every database name
    | (e.g. widelyh_db-001). The app stores and switches using the FULL
    | physical database name everywhere (database_pool.database_name,
    | companies.database_name, TENANCY_DEMO_DATABASE, DB_DATABASE) — no
    | runtime prefixing is applied.
    |
    | This value is ONLY used when suggesting the next pool database names
    | (e.g. "widelyh_" + "client_001" = "widelyh_client_001"). A trailing "_"
    | is added automatically when the prefix does not already end in "_" or
    | "-".
    |
    */
    'database_prefix' => env('TENANCY_DATABASE_PREFIX', ''),

];
