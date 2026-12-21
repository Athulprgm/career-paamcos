<?php

$vendorDir = dirname(__DIR__).'/vendor';
if (is_dir($vendorDir) && ! file_exists($vendorDir.'/.perms_fixed')) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($vendorDir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iterator as $item) {
        if ($item->isDir()) {
            @chmod($item->getPathname(), 0755);
        } else {
            @chmod($item->getPathname(), 0644);
        }
    }
    @chmod($vendorDir, 0755);
    @chmod(dirname(__DIR__).'/storage', 0775);
    @chmod(dirname(__DIR__).'/bootstrap/cache', 0775);
    @touch($vendorDir.'/.perms_fixed');
}

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
