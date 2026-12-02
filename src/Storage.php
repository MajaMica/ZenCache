<?php

declare(strict_types=1);

namespace ZenCache;

final class Storage
{
    private const LOCK_SLOTS = 64;

    public function __construct(
        private readonly string $directory,
        private readonly int $ttl,
        private readonly int $maxEntrySize
    ) {
    }

    public function key(string $identity): string
    {
        return hash('sha256', $identity);
    }

    public function isAvailable(): bool
    {
        return is_dir($this->directory)
            && is_readable($this->directory)
            && is_writable($this->directory);
    }

    public function read(string $key): ?string
    {
        $path = $this->path($key);

        clearstatcache(true, $path);

        $modified = @filemtime($path);

        if ($modified === false || time() - $modified >= $this->ttl) {
            return null;
        }

        $content = @file_get_contents(
            $path,
            false,
            null,
            0,
            $this->maxEntrySize + 1
        );

        if (
            $content === false ||
            $content === '' ||
            strlen($content) > $this->maxEntrySize
        ) {
            return null;
        }

        return $content;
    }

    public function write(string $key, string $content): bool
    {
        if (
            !$this->isAvailable() ||
            $content === '' ||
            strlen($content) > $this->maxEntrySize
        ) {
            return false;
        }

        $path = $this->path($key);
        $temporary = @tempnam($this->directory, 'zen-');

        if ($temporary === false) {
            return false;
        }

        try {
            if (dirname($temporary) !== realpath($this->directory)) {
                return false;
            }

            if (!@chmod($temporary, 0600)) {
                return false;
            }

            $written = @file_put_contents($temporary, $content);

            if ($written !== strlen($content)) {
                return false;
            }

            return @rename($temporary, $path);
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    public function acquireLock(string $key): mixed
    {
        if (!$this->isAvailable()) {
            return null;
        }

        $this->path($key);

        $slot = hexdec(substr($key, 0, 2)) % self::LOCK_SLOTS;

        $path = sprintf(
            '%s/slot-%02d.lock',
            $this->directory,
            $slot
        );

        $handle = @fopen($path, 'c');

        if ($handle === false) {
            return null;
        }

        if (!@chmod($path, 0600)) {
            fclose($handle);

            return null;
        }

        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        return $handle;
    }

    public function releaseLock(mixed $handle): void
    {
        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function delete(string $key): bool
    {
        $path = $this->path($key);

        return !is_file($path) || @unlink($path);
    }

    private function path(string $key): string
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $key)) {
            throw new \InvalidArgumentException('Invalid cache key');
        }

        return $this->directory . '/' . $key . '.json';
    }
}