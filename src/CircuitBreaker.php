<?php

declare(strict_types=1);

namespace ZenCache;

final class CircuitBreaker
{
    private const OPEN = 'open';

    private const CLOSED = 'closed';

    public function __construct(
        private readonly string $directory
    ) {
    }

    public function isAvailable(): bool
    {
        clearstatcache(true, $this->directory);

        return is_dir($this->directory) &&
            is_readable($this->directory) &&
            is_writable($this->directory);
    }

    public function isOperational(): bool
    {
        if (!$this->isAvailable()) {
            return false;
        }

        $path = $this->path();

        clearstatcache(true, $path);

        $state = @file_get_contents(
            $path,
            false,
            null,
            0,
            7
        );

        return $state === self::CLOSED;
    }

    public function suspend(): bool
    {
        return $this->writeState(self::OPEN);
    }

    public function resume(): bool
    {
        return $this->writeState(self::CLOSED);
    }

    public function acquireLock(
    bool $blocking = false,
    bool $shared = false
): mixed {
    if (!$this->isAvailable()) {
        return null;
    }

    $path = $this->directory . '/state.lock';

    $handle = @fopen($path, 'c');

    if ($handle === false) {
        return null;
    }

    if (!@chmod($path, 0600)) {
        fclose($handle);

        return null;
    }

    $operation = $shared ? LOCK_SH : LOCK_EX;

    if (!$blocking) {
        $operation |= LOCK_NB;
    }

    if (!@flock($handle, $operation)) {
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

    private function writeState(string $state): bool
    {
        if (!$this->isAvailable()) {
            return false;
        }

        $temporary = @tempnam(
            $this->directory,
            'state-'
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
                    $state
                ) !== strlen($state)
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

    private function path(): string
    {
        return $this->directory . '/state';
    }
}