<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

try {
    $bootstrap = __DIR__ . '/zencache/bootstrap.php';

    if (!is_file($bootstrap) || !is_readable($bootstrap)) {
        throw new \RuntimeException('Bootstrap unavailable');
    }

    require_once $bootstrap;
} catch (\Throwable $exception) {
    error_log(
        'ZenCache initialization failed: ' .
        $exception->getMessage()
    );

    if (!headers_sent()) {
        header('X-ZenCache: BYPASS');
    }
}