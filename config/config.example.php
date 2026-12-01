<?php
declare(strict_types=1);

$baseDir = dirname(__DIR__);
$restrictedPublicLayout = basename($baseDir) === '_private';

return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'database' => 'evermeals',
        'username' => 'CHANGE_ME',
        'password' => 'CHANGE_ME',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'name' => 'Evermeals',
        'timezone' => 'Europe/Berlin',
        'secure_cookies' => true,
        'private_storage_in_public' => $restrictedPublicLayout,
        'private_dir' => $baseDir,
        'public_dir' => $restrictedPublicLayout ? dirname($baseDir) : $baseDir . '/public',
        'upload_dir' => $baseDir . '/storage/uploads',
        'log_dir' => $restrictedPublicLayout ? null : $baseDir . '/storage/logs',
        'max_image_bytes' => 5 * 1024 * 1024,
    ],
];
