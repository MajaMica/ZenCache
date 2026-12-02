<?php

declare(strict_types=1);

namespace ZenCache;

final class Entry
{
    public function __construct(
        public readonly int $statusCode,
        public readonly array $headers,
        public readonly string $html
    ) {
    }

    public function encode(): string
    {
        return json_encode(
            [
                'status' => $this->statusCode,
                'headers' => $this->headers,
                'html' => $this->html,
            ],
            JSON_THROW_ON_ERROR |
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES
        );
    }

    public static function decode(string $content): ?self
    {
        try {
            $data = json_decode(
                $content,
                true,
                16,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException) {
            return null;
        }

        if (
            !is_array($data) ||
            !isset($data['status'], $data['headers'], $data['html']) ||
            $data['status'] !== 200 ||
            !is_array($data['headers']) ||
            !array_is_list($data['headers']) ||
            !is_string($data['html']) ||
            $data['html'] === ''
        ) {
            return null;
        }

        foreach ($data['headers'] as $header) {
            if (!is_string($header)) {
                return null;
            }
        }

        return new self(
            $data['status'],
            $data['headers'],
            $data['html']
        );
    }
}