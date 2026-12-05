<?php

// Pastikan seluruh direktori cache & storage sementara di /tmp tersedia pada Vercel
$tmpDirs = [
    '/tmp/views',
    '/tmp/storage/app/private',
    '/tmp/storage/app/public',
    '/tmp/storage/framework/cache/data',
    '/tmp/storage/framework/sessions',
    '/tmp/storage/framework/views',
    '/tmp/storage/logs',
];

foreach ($tmpDirs as $dir) {
    if (! is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
}

// Pastikan Symfony/Laravel tidak menganggap '/api' sebagai basePath dari SCRIPT_NAME '/api/index.php'
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

try {
    require __DIR__ . '/../public/index.php';
} catch (\Throwable $e) {
    error_log('[RAJASH Vercel Bootstrap Error] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

    if (! headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=UTF-8');
    }

    echo json_encode([
        'status' => 'error',
        'message' => 'Internal server error during application bootstrap.',
    ]);
}
