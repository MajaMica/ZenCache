<?php

declare(strict_types=1);

use ZenCache\Entry;

require_once __DIR__ . '/../../src/Entry.php';

$passed = 0;
$failed = 0;

function check(string $name, bool $condition): void
{
    global $passed, $failed;

    if ($condition) {
        $passed++;
        echo "PASS: {$name}\n";
    } else {
        $failed++;
        echo "FAIL: {$name}\n";
    }
}

$html = '<html><body>ZenCache</body></html>';

$headers = [
    'Content-Type: text/html; charset=UTF-8',
    'Vary: Accept-Encoding',
    'Link: <https://example.com/wp-json/>; rel="https://api.w.org/"',
];

$entry = new Entry(200, $headers, $html);

check(
    'Create cache entry',
    $entry instanceof Entry
);

check(
    'Preserve status code',
    $entry->statusCode === 200
);

check(
    'Preserve headers',
    $entry->headers === $headers
);

check(
    'Preserve HTML body',
    $entry->html === $html
);

$encoded = $entry->encode();

check(
    'Encode cache entry',
    $encoded !== ''
);

$decoded = Entry::decode($encoded);

check(
    'Decode cache entry',
    $decoded instanceof Entry
);

check(
    'Round trip status code',
    $decoded?->statusCode === $entry->statusCode
);

check(
    'Round trip headers',
    $decoded?->headers === $entry->headers
);

check(
    'Round trip HTML',
    $decoded?->html === $entry->html
);

$unicodeHtml = '<html><body>Čćžšđ — Привет</body></html>';

$unicodeEntry = new Entry(
    200,
    $headers,
    $unicodeHtml
);

check(
    'Preserve Unicode content',
    Entry::decode($unicodeEntry->encode())?->html === $unicodeHtml
);

$multipleHeaders = [
    'Content-Type: text/html',
    'Link: <https://example.com/first>',
    'Link: <https://example.com/second>',
];

$multipleEntry = new Entry(
    200,
    $multipleHeaders,
    $html
);

check(
    'Preserve repeated headers and order',
    Entry::decode($multipleEntry->encode())?->headers === $multipleHeaders
);

foreach ([
    '',
    'invalid-json',
    '{',
    'null',
    'true',
    '123',
    '[]',
    '{}',
] as $invalid) {
    check(
        "Reject invalid entry: '{$invalid}'",
        Entry::decode($invalid) === null
    );
}

$validData = [
    'status' => 200,
    'headers' => $headers,
    'html' => $html,
];

foreach (['status', 'headers', 'html'] as $field) {
    $data = $validData;

    unset($data[$field]);

    check(
        "Reject missing field: {$field}",
        Entry::decode(
            json_encode($data, JSON_THROW_ON_ERROR)
        ) === null
    );
}

foreach ([
    ['status' => 404],
    ['status' => 500],
    ['status' => '200'],
    ['headers' => 'Content-Type: text/html'],
    ['headers' => [123]],
    ['headers' => ['Content-Type' => 'text/html']],
    ['headers' => [null]],
    ['html' => ''],
    ['html' => null],
    ['html' => 123],
    ['html' => []],
] as $index => $invalidData) {
    check(
        'Reject malformed entry ' . ($index + 1),
        Entry::decode(
            json_encode(
                array_replace($validData, $invalidData),
                JSON_THROW_ON_ERROR
            )
        ) === null
    );
}

echo "\nPassed: {$passed}\n";
echo "Failed: {$failed}\n";

exit($failed > 0 ? 1 : 0);