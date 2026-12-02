<?php

declare(strict_types=1);

namespace ZenCache;

final class Cache
{
    public function __construct(
        private readonly array $config,
        private readonly Request $request,
        private readonly Storage $storage,
        private readonly Invalidation $invalidation,
        private readonly CircuitBreaker $breaker,
        private readonly ?Diagnostics $diagnostics = null
    ) {
    }

    public function run(): void
    {
        if (
            headers_sent() ||
            !$this->isRequestCacheable() ||
            !$this->storage->isAvailable()
        ) {
            $this->status('BYPASS');

            return;
        }

        $this->diagnostics?->start('lock');

        try {
            $controlLock = $this->breaker->acquireLock(false, true);
        } finally {
            $this->diagnostics?->stop('lock');
        }

        if ($controlLock === null) {
            $this->status('BYPASS');

            return;
        }

        $entry = null;
        $generation = null;
        $key = null;
        $lock = null;

        try {
            if (!$this->breaker->isOperational()) {
                $this->status('BYPASS');

                return;
            }

            $generation = $this->invalidation->generation();

            if ($generation === null) {
                $this->status('BYPASS');

                return;
            }

            $key = $this->storage->key(
                $this->identity($generation)
            );

            $entry = $this->readEntry($key);

            if ($entry === null) {
                $this->diagnostics?->start('lock');

                try {
                    $lock = $this->storage->acquireLock($key);
                } finally {
                    $this->diagnostics?->stop('lock');
                }

                if ($lock === null) {
                    $this->status('BYPASS');

                    return;
                }

                $entry = $this->readEntry($key);
            }
        } catch (\Throwable $exception) {
            $this->storage->releaseLock($lock);

            error_log(
                'ZenCache: ' . $exception->getMessage()
            );

            $this->status('BYPASS');

            return;
        } finally {
            $this->breaker->releaseLock($controlLock);
        }

        if ($entry !== null) {
            $this->storage->releaseLock($lock);
            $this->serve($entry);
        }

        $this->status('MISS');

        $interrupted = false;

        $started = ob_start(
            function (string $html, int $phase) use (
                $key,
                $generation,
                $lock,
                &$interrupted
            ): string {
                $final = ($phase & PHP_OUTPUT_HANDLER_FINAL) !== 0;
                $clean = ($phase & PHP_OUTPUT_HANDLER_CLEAN) !== 0;
                $flush = ($phase & PHP_OUTPUT_HANDLER_FLUSH) !== 0;

                if (!$final || $clean || $flush) {
                    $interrupted = true;
                }

                try {
                    if (
                        $final &&
                        !$interrupted &&
                        ($phase & PHP_OUTPUT_HANDLER_START) !== 0
                    ) {
                        $this->writeEntry(
                            $key,
                            $generation,
                            $html
                        );
                    }
                } catch (\Throwable $exception) {
                    error_log(
                        'ZenCache: ' . $exception->getMessage()
                    );
                } finally {
                    if ($final) {
                        $this->storage->releaseLock($lock);
                    }
                }

                return $html;
            }
        );

        if (!$started) {
            $this->storage->releaseLock($lock);
            $this->status('BYPASS');
        }
    }

    private function isRequestCacheable(): bool
    {
        $this->diagnostics?->start('request');

        try {
            return $this->request->isCacheable();
        } finally {
            $this->diagnostics?->stop('request');
        }
    }

    private function identity(string $generation): string
    {
        return implode('|', [
            $this->config['version'],
            $generation,
            'https',
            $this->request->host(),
            $this->request->uri(),
            $this->request->cookieIdentity(),
        ]);
    }

    private function readEntry(string $key): ?Entry
    {
        $this->diagnostics?->start('storage');

        try {
            $content = $this->storage->read($key);
        } finally {
            $this->diagnostics?->stop('storage');
        }

        if ($content === null) {
            return null;
        }

        $this->diagnostics?->start('validation');

        try {
            $entry = Entry::decode($content);

            if ($entry === null) {
                return null;
            }

            $response = new Response(
                $this->config,
                $entry->statusCode,
                $entry->headers,
                $entry->html
            );

            if (!$response->isCacheable()) {
                return null;
            }

            $policy = new HeaderPolicy();

            if ($policy->filter($entry->headers) !== $entry->headers) {
                return null;
            }

            return $entry;
        } finally {
            $this->diagnostics?->stop('validation');
        }
    }

    private function writeEntry(
        string $key,
        string $generation,
        string $html
    ): bool {
        if (!$this->isResponseCacheable($html)) {
            return false;
        }

        $policy = new HeaderPolicy();

        $headers = $policy->filter(headers_list());

        if ($headers === null) {
            return false;
        }

        $entry = new Entry(
            (int) http_response_code(),
            $headers,
            $html
        );

        $content = $entry->encode();

        $controlLock = $this->breaker->acquireLock(false, true);

        if ($controlLock === null) {
            return false;
        }

        try {
            if (
                !$this->breaker->isOperational() ||
                $this->invalidation->generation() !== $generation
            ) {
                return false;
            }

            return $this->storage->write(
                $key,
                $content
            );
        } finally {
            $this->breaker->releaseLock($controlLock);
        }
    }

    private function isResponseCacheable(string $html): bool
    {
        if (headers_sent()) {
            return false;
        }

        if (
            !function_exists('doing_action') ||
            !doing_action('shutdown')
        ) {
            return false;
        }

        $error = error_get_last();

        if (
            $error !== null &&
            in_array($error['type'], [
                E_ERROR,
                E_PARSE,
                E_CORE_ERROR,
                E_COMPILE_ERROR,
                E_USER_ERROR,
                E_RECOVERABLE_ERROR,
            ], true)
        ) {
            return false;
        }

        $response = new Response(
            $this->config,
            (int) http_response_code(),
            headers_list(),
            $html
        );

        return $response->isCacheable();
    }

    private function serve(Entry $entry): never
    {
        http_response_code($entry->statusCode);

        $seen = [];

        foreach ($entry->headers as $header) {
            $name = strtolower(explode(':', $header, 2)[0]);

            header($header, !isset($seen[$name]));

            $seen[$name] = true;
        }

        header('Cache-Control: private, no-store', true);

        $this->status('HIT');

        $this->emitDiagnostics();

        echo $entry->html;

        exit;
    }

    private function emitDiagnostics(): void
    {
        if (
            $this->diagnostics === null ||
            !$this->diagnostics->isEnabled() ||
            headers_sent()
        ) {
            return;
        }

        $this->diagnostics->stop('total');

        $timing = $this->diagnostics->serverTiming();

        if ($timing !== '') {
            header('Server-Timing: ' . $timing, false);
        }
    }

    private function status(string $status): void
    {
        if (!headers_sent()) {
            header('X-ZenCache: ' . $status);
        }
    }
}