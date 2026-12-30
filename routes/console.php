<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ── Shared Demo Environment ──────────────────────────────────────
// Reset the demo database weekly — Sunday 03:00 WAT.
// Drops all tables, re-runs migrations, and re-seeds realistic data
// so demo.widelyhr.com always shows a clean, populated environment.
//
// Skipped when the demo environment is disabled (staging): when
// TENANCY_DEMO_SUBDOMAIN / TENANCY_DEMO_DATABASE are empty this block
// registers nothing, so staging can never reset production's demo DB.
if (config('tenancy.demo_subdomain') && config('tenancy.demo_database')) {
    Schedule::job(new \App\Jobs\ResetDemoDatabase())
        ->weekly()
        ->sundays()
        ->at('03:00')
        ->withoutOverlapping();
}
