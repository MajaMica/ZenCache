<?php

declare(strict_types=1);

namespace ZenCache;

final class Invalidation
{
    public function __construct(
        private readonly string $directory
    ) {
    }

    public function generation(): ?string
    {
        $path = $this->path();

        clearstatcache(true, $path);

        $value = @file_get_contents(
            $path,
            false,
            null,
            0,
            33
        );

        if (
            $value === false ||
            !preg_match('/\A[a-f0-9]{32}\z/', $value)
        ) {
            return null;
        }

        return $value;
    }

    public function invalidate(): bool
    {
        if (
            !is_dir($this->directory) ||
            !is_writable($this->directory)
        ) {
            return false;
        }

        $generation = bin2hex(random_bytes(16));

        $temporary = @tempnam(
            $this->directory,
            'generation-'
        );

        if ($temporary === false) {
            return false;
        }

        try {
            if (
                dirname($temporary) !==
                realpath($this->directory)
            ) {
                return false;
            }

            if (!@chmod($temporary, 0600)) {
                return false;
            }

            if (
                @file_put_contents(
                    $temporary,
                    $generation
                ) !== strlen($generation)
            ) {
                return false;
            }

            return @rename(
                $temporary,
                $this->path()
            );
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    public function revoke(): bool
    {
        clearstatcache(true, $this->directory);

        if (
            !is_dir($this->directory) ||
            !is_readable($this->directory) ||
            !is_writable($this->directory)
        ) {
            return false;
        }

        $path = $this->path();

        clearstatcache(true, $path);

        if (is_link($path) || is_dir($path)) {
            return false;
        }

        if (!file_exists($path)) {
            return true;
        }

        if (!is_file($path)) {
            return false;
        }

        if (!@unlink($path)) {
            return false;
        }

        clearstatcache(true, $path);

        return !file_exists($path) &&
            !is_link($path);
    }

    private function path(): string
    {
        return $this->directory . '/generation';
    }
}