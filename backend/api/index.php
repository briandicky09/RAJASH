<?php

// Pastikan direktori cache sementara di /tmp tersedia pada environment serverless Vercel
$tmpDirs = [
    '/tmp/views',
    '/tmp/storage/framework/views',
    '/tmp/storage/framework/cache',
    '/tmp/storage/framework/sessions',
    '/tmp/storage/logs',
];

foreach ($tmpDirs as $dir) {
    if (! is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
}

// Teruskan seluruh request ke front controller Laravel
require __DIR__ . '/../public/index.php';
