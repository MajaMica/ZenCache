<?php

declare(strict_types=1);

namespace ZenCache;

final class Response
{
    public function __construct(
        private readonly array $config,
        private readonly int $statusCode,
        private readonly array $headers,
        private readonly string $html
    ) {
    }

    public function isCacheable(): bool
    {
        if ($this->statusCode !== 200) {
            return false;
        }

        if (
            $this->html === '' ||
            strlen($this->html) > $this->config['max_entry_size']
        ) {
            return false;
        }

        if (!preg_match('/<\/html>\s*\z/i', $this->html)) {
            return false;
        }

        return $this->hasValidHeaders();
    }

    private function hasValidHeaders(): bool
    {
        $contentTypeFound = false;

        foreach ($this->headers as $header) {
            $parts = explode(':', $header, 2);

            if (count($parts) !== 2) {
                return false;
            }

            $name = strtolower(trim($parts[0]));
            $value = strtolower(trim($parts[1]));

            if (in_array($name, [
                'set-cookie',
                'location',
                'content-range',
                'content-encoding',
                'www-authenticate',
                'refresh',
            ], true)) {
                return false;
            }

            if ($name === 'content-type') {
                if (
                    $contentTypeFound ||
                    !preg_match('/\Atext\/html(?:\s*;|\z)/i', $value)
                ) {
                    return false;
                }

                $contentTypeFound = true;
            }

            if (
                $name === 'cache-control' &&
                preg_match('/\b(private|no-store|no-cache)\b/i', $value)
            ) {
                return false;
            }

            if (
                $name === 'vary' &&
                $value !== 'accept-encoding'
            ) {
                return false;
            }
        }

        return $contentTypeFound;
    }
}