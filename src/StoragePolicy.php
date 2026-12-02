<?php

declare(strict_types=1);

namespace ZenCache;

final class StoragePolicy
{
    public static function validate(
        array $config,
        array $publicRoots
    ): bool {
        $storage = self::resolve($config['storage'] ?? null);
        $control = self::resolve($config['control_storage'] ?? null);

        if ($storage === null || $control === null) {
            return false;
        }

        if (self::overlaps($storage, $control)) {
            return false;
        }

        if ($publicRoots === []) {
            return false;
        }

        foreach ($publicRoots as $root) {
            if (
                !is_string($root) ||
                !str_starts_with($root, '/') ||
                str_contains($root, "\0")
            ) {
                return false;
            }

            $resolved = realpath($root);

            if ($resolved === false || !is_dir($resolved)) {
                return false;
            }

            if (
                self::overlaps($storage, $resolved) ||
                self::overlaps($control, $resolved)
            ) {
                return false;
            }
        }

        return true;
    }

    private static function resolve(mixed $path): ?string
    {
        if (
            !is_string($path) ||
            !str_starts_with($path, '/') ||
            str_contains($path, "\0")
        ) {
            return null;
        }

        clearstatcache(true);

        $resolved = realpath($path);

        if (
            $resolved === false ||
            $resolved === '/' ||
            !is_dir($resolved) ||
            !is_readable($resolved) ||
            !is_writable($resolved) ||
            !is_executable($resolved)
        ) {
            return null;
        }

        return $resolved;
    }

    private static function overlaps(
        string $first,
        string $second
    ): bool {
        return $first === $second ||
            str_starts_with($first, rtrim($second, '/') . '/') ||
            str_starts_with($second, rtrim($first, '/') . '/');
    }
}
