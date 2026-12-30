<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/**
 * WidelyHR cPanel document-root wrapper — PRODUCTION.
 *
 * Deployed to:
 *   /home/quickerf/public_html/widelyhr.com/index.php
 *   /home/quickerf/public_html/_wildcard_.widelyhr.com/index.php
 *   /home/quickerf/public_html/demo.widelyhr.com/index.php
 *
 * The Laravel application lives outside public_html in
 * /home/quickerf/widelyhr.
 */

$appPath = dirname(__DIR__, 2) . '/widelyhr';

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $appPath . '/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require $appPath . '/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once $appPath . '/bootstrap/app.php';

$app->handleRequest(Request::capture());
