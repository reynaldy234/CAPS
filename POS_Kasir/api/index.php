<?php

// Ensure writable /tmp directories exist on Vercel's read-only serverless filesystem.
foreach ([
    '/tmp/views',
    '/tmp/storage/framework/cache/data',
    '/tmp/storage/framework/sessions',
    '/tmp/storage/framework/views',
    '/tmp/storage/logs',
    '/tmp/storage/app/public',
] as $dir) {
    if (! is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
}

// Prevent Symfony/Laravel from treating "/api" as the application base path
// (since Vercel executes this entrypoint at /api/index.php), which would
// otherwise strip "/api" off incoming "/api/*" routes.
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

// Forward Vercel serverless requests to Laravel's front controller.
require __DIR__.'/../public/index.php';
