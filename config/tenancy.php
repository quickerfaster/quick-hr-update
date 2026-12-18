<?php

return [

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

];
