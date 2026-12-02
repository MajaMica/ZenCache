<?php

declare(strict_types=1);

return [
    'version' => '0.1.0',
    'enabled' => false,
    'diagnostics' => false,
    'ttl' => 300,
    'storage' => '',
    'control_storage' => '',
    'public_roots' => [],
    'max_entry_size' => 2 * 1024 * 1024,
    'max_record_size' => 4 * 1024 * 1024,
    'allowed_hosts' => [
        'example.com',
    ],
    'allowed_paths' => [
        '/',
    ],
    'allowed_methods' => [
        'GET',
    ],
    'allowed_cookies' => [],
];
