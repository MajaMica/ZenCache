<?php

declare(strict_types=1);

namespace ZenCache;

final class HeaderPolicy
{
    private const PRESERVE = [
        'content-type',
        'content-language',
        'link',
        'x-content-type-options',
        'x-frame-options',
        'referrer-policy',
    ];

    private const OMIT = [
        'content-length',
        'x-powered-by',
        'x-zencache',
    ];

    public function filter(array $headers): ?array
    {
        $result = [];

        foreach ($headers as $header) {
            if (
                !is_string($header) ||
                preg_match('/[\x00-\x1F\x7F]/', $header)
            ) {
                return null;
            }

            $parts = explode(':', $header, 2);

            if (count($parts) !== 2) {
                return null;
            }

            if (!preg_match('/\A[a-zA-Z0-9-]+\z/', $parts[0])) {
                return null;
            }

            $name = strtolower($parts[0]);
            $value = trim($parts[1]);

           if ($value === '') {
                return null;
            }

            if (in_array($name, self::PRESERVE, true)) {
                $result[] = $header;
                continue;
            }

            if (in_array($name, self::OMIT, true)) {
                continue;
            }

            if (
                $name === 'vary' &&
                strtolower($value) === 'accept-encoding'
            ) {
                $result[] = $header;
                continue;
            }

            return null;
        }

        return $result;
    }
}