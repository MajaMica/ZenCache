<?php

declare(strict_types=1);

namespace ZenCache;

final class InvalidationCoordinator
{
    public function __construct(
        private readonly CircuitBreaker $breaker,
        private readonly Invalidation $invalidation
    ) {
    }

    public function invalidate(): bool
    {
        $lock = null;

        try {
            $lock = $this->breaker->acquireLock(true);

            if ($lock === null) {
                error_log(
                    'ZenCache: Cannot acquire invalidation lock'
                );

                $this->failClosed();

                return false;
            }

            if (!$this->breaker->suspend()) {
                $this->failClosed();

                return false;
            }

            if (!$this->invalidation->invalidate()) {
                $this->failClosed();

                return false;
            }

            if (!$this->breaker->resume()) {
                $this->failClosed();

                return false;
            }

            return true;
        } catch (\Throwable $exception) {
            $this->failClosed();

            error_log(
                'ZenCache invalidation failed: ' .
                $exception->getMessage()
            );

            return false;
        } finally {
            $this->breaker->releaseLock($lock);
        }
    }

    private function failClosed(): void
    {
        try {
            if (!$this->breaker->suspend()) {
                error_log(
                    'ZenCache: Emergency suspension failed'
                );
            }
        } catch (\Throwable $exception) {
            error_log(
                'ZenCache: ' . $exception->getMessage()
            );
        }

        try {
            if (!$this->invalidation->revoke()) {
                error_log(
                    'ZenCache: Generation revocation failed'
                );
            }
        } catch (\Throwable $exception) {
            error_log(
                'ZenCache: ' . $exception->getMessage()
            );
        }
    }
}