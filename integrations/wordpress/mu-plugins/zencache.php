<?php

declare(strict_types=1);

namespace ZenCache;

if (!defined('ABSPATH')) {
    exit;
}

function validateStorageConfiguration(array $config): bool
{
    $policy = dirname(__DIR__) . '/zencache/StoragePolicy.php';

    if (!is_file($policy) || !is_readable($policy)) {
        return false;
    }

    require_once $policy;

    $publicRoots = $config['public_roots'] ?? [];

    if (!is_array($publicRoots) || $publicRoots === []) {
        return false;
    }

    $publicRoots[] = ABSPATH;

    if (PHP_SAPI !== 'cli') {
        $publicRoots[] = $_SERVER['DOCUMENT_ROOT'] ?? '';
    }

    return StoragePolicy::validate($config, $publicRoots);
}

function invalidateCache(): void
{
    $config = null;

    try {
        $engine = dirname(__DIR__) . '/zencache';

        $configPath = $engine . '/config.php';

        if (!is_file($configPath) || !is_readable($configPath)) {
            throw new \RuntimeException(
                'Configuration unavailable'
            );
        }

        $config = require $configPath;

        if (!$config['enabled']) {
            return;
        }

        if (!validateStorageConfiguration($config)) {
            error_log('ZenCache: Invalid storage configuration');

            return;
        }

        $dependencies = [
            'CircuitBreaker.php',
            'Invalidation.php',
            'InvalidationCoordinator.php',
        ];

        foreach ($dependencies as $dependency) {
            $path = $engine . '/' . $dependency;

            if (!is_file($path) || !is_readable($path)) {
                throw new \RuntimeException(
                    'Invalidation dependency unavailable: ' .
                    $dependency
                );
            }
        }

        foreach ($dependencies as $dependency) {
            require_once $engine . '/' . $dependency;
        }

        $breaker = new CircuitBreaker(
            $config['control_storage']
        );

        $invalidation = new Invalidation(
            $config['storage']
        );

        $coordinator = new InvalidationCoordinator(
            $breaker,
            $invalidation
        );

        if (!$coordinator->invalidate()) {
            error_log(
                'ZenCache: Coordinated invalidation failed'
            );
        }

    } catch (\Throwable $exception) {
        if (is_array($config)) {
            emergencyInvalidate($config);
        }

        error_log(
            'ZenCache invalidation failed: ' .
            $exception->getMessage()
        );
    }
}

function emergencyInvalidate(array $config): void
{
    try {
        if (!validateStorageConfiguration($config)) {
            error_log('ZenCache: Invalid emergency storage configuration');

            return;
        }
    } catch (\Throwable $exception) {
        error_log('ZenCache: Emergency storage validation failed');

        return;
    }

    $control = $config['control_storage'] ?? null;
    $storage = $config['storage'] ?? null;

    if (
        !is_string($control) ||
        !is_string($storage) ||
        $control === '' ||
        $storage === ''
    ) {
        error_log(
            'ZenCache: Invalid emergency configuration'
        );

        return;
    }

    $lock = null;

    try {
        if (is_dir($control) && is_writable($control)) {
            $lock = @fopen($control . '/state.lock', 'c');

            if (is_resource($lock)) {
                if (
                    !@chmod($control . '/state.lock', 0600) ||
                    !@flock($lock, LOCK_EX)
                ) {
                    fclose($lock);
                    $lock = null;
                }
            }
        }

        if (!is_resource($lock)) {
            error_log(
                'ZenCache: Emergency lock unavailable'
            );
        }

        $paths = [
            $control . '/state',
            $storage . '/generation',
        ];

        foreach ($paths as $path) {
            clearstatcache(true, $path);

            if (is_link($path) || is_dir($path)) {
                error_log(
                    'ZenCache: Invalid emergency revocation target'
                );

                continue;
            }

            if (!file_exists($path)) {
                continue;
            }

            if (!is_file($path) || !@unlink($path)) {
                error_log(
                    'ZenCache: Emergency revocation failed'
                );
            }
        }
    } finally {
        if (is_resource($lock)) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

$hooks = [
    'save_post',
    'deleted_post',
    'wp_update_nav_menu',
    'set_object_terms',
    'edited_term',
    'deleted_term',
    'switch_theme',
    'customize_save_after',
];

foreach ($hooks as $hook) {
    add_action(
        $hook,
        __NAMESPACE__ . '\\invalidateCache',
        100,
        0
    );
}