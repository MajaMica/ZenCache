<?php

declare(strict_types=1);

namespace ZenCache;

final class Request
{
    public function __construct(
        private readonly array $config,
        private readonly array $server,
        private readonly array $cookies
    ) {
    }

    public function isCacheable(): bool
    {
        if (!$this->config['enabled']) {
            return false;
        }

        if (!$this->isHttps()) {
            return false;
        }

        if (!in_array($this->method(), $this->config['allowed_methods'], true)) {
            return false;
        }

        if (!in_array($this->host(), $this->config['allowed_hosts'], true)) {
            return false;
        }

        if (!in_array($this->uri(), $this->config['allowed_paths'], true)) {
            return false;
        }

        if (
            ($this->server['HTTP_AUTHORIZATION'] ?? '') !== '' ||
            isset($this->server['REDIRECT_HTTP_AUTHORIZATION']) ||
            isset($this->server['PHP_AUTH_USER']) ||
            isset($this->server['PHP_AUTH_PW']) ||
            isset($this->server['HTTP_RANGE']) ||
            isset($this->server['HTTP_IF_RANGE']) ||
            isset($this->server['HTTP_IF_NONE_MATCH']) ||
            isset($this->server['HTTP_IF_MODIFIED_SINCE']) ||
            isset($this->server['HTTP_IF_MATCH']) ||
            isset($this->server['HTTP_IF_UNMODIFIED_SINCE'])
        ) {
            return false;
        }

        if (
            !empty($this->server['QUERY_STRING']) ||
            !empty($this->server['HTTP_X_REQUESTED_WITH'])
        ) {
            return false;
        }

        return $this->cookieIdentity() !== null;
    }

    public function method(): string
    {
        return $this->server['REQUEST_METHOD'] ?? '';
    }

    public function host(): string
    {
        return strtolower($this->server['HTTP_HOST'] ?? '');
    }

    public function uri(): string
    {
        return $this->server['REQUEST_URI'] ?? '';
    }

    public function isHttps(): bool
    {
        return in_array(
            strtolower((string) ($this->server['HTTPS'] ?? '')),
            ['on', '1'],
            true
        );
    }

    public function cookieIdentity(): ?string
    {
        $allowed = $this->config['allowed_cookies'] ?? null;
        $raw = $this->server['HTTP_COOKIE'] ?? '';

        if (!is_array($allowed) || !is_string($raw)) {
            return null;
        }

        if ($allowed === []) {
            return $raw === '' && $this->cookies === []
                ? hash('sha256', '')
                : null;
        }

        if (count($allowed) !== 1 || count($this->cookies) !== 1) {
            return null;
        }

        $name = array_key_first($allowed);
        $values = $allowed[$name];

        if (
            !is_string($name) ||
            preg_match('/\A[A-Za-z0-9_-]+\z/', $name) !== 1 ||
            !is_array($values) ||
            $values === []
        ) {
            return null;
        }

        foreach ($values as $value) {
            if (
                !is_string($value) ||
                preg_match('/\A[A-Za-z0-9_-]+\z/', $value) !== 1
            ) {
                return null;
            }
        }

        $value = $this->cookies[$name] ?? null;

        if (
            !is_string($value) ||
            !in_array($value, $values, true) ||
            trim($raw, " \t") !== $name . '=' . $value
        ) {
            return null;
        }

        return hash('sha256', $name . '=' . $value);
    }
}
