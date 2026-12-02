<?php

declare(strict_types=1);

use ZenCache\HeaderPolicy;

require_once __DIR__ . '/../../src/HeaderPolicy.php';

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

$policy = new HeaderPolicy();

$allowed = [
    'Content-Type: text/html; charset=UTF-8',
    'Content-Language: en',
    'Link: <https://example.com/wp-json/>',
    'X-Content-Type-Options: nosniff',
    'X-Frame-Options: SAMEORIGIN',
    'Referrer-Policy: strict-origin-when-cross-origin',
    'Vary: Accept-Encoding',
];

foreach ($allowed as $header) {
    check(
        "Preserve header: {$header}",
        $policy->filter([$header]) === [$header]
    );
}

check(
    'Preserve complete header collection',
    $policy->filter($allowed) === $allowed
);

$omitted = [
    'Content-Length: 205190',
    'X-Powered-By: PHP',
    'X-ZenCache: MISS',
];

foreach ($omitted as $header) {
    check(
        "Omit header: {$header}",
        $policy->filter([$header]) === []
    );
}

check(
    'Filter mixed header collection',
    $policy->filter(
        array_merge($allowed, $omitted)
    ) === $allowed
);

$rejected = [
    'Set-Cookie: PHPSESSID=test',
    'Authorization: Bearer test',
    'Location: /login/',
    'Content-Encoding: gzip',
    'Content-Range: bytes 0-100/200',
    'WWW-Authenticate: Basic',
    'Refresh: 0; url=/login/',
    'Content-Security-Policy: script-src self',
    'Content-Security-Policy-Report-Only: default-src self',
    'Cache-Control: private',
    'Cache-Control: no-store',
    'Cache-Control: public',
    'Vary: Cookie',
    'Vary: Authorization',
    'Vary: Accept-Language',
    'Vary: User-Agent',
    'Vary: *',
    'Vary: Accept-Encoding, Cookie',
    'Transfer-Encoding: chunked',
    'Connection: keep-alive',
    'X-Unknown-Header: test',
];

foreach ($rejected as $header) {
    check(
        "Reject header: {$header}",
        $policy->filter([$header]) === null
    );
}

check(
    'Reject entire collection containing unsafe header',
    $policy->filter(
        array_merge($allowed, ['Set-Cookie: session=test'])
    ) === null
);

$malformed = [
    '',
    'Content-Type',
    ': text/html',
    'Content-Type:',
    "Content-Type: text/html\r\nSet-Cookie: session=test",
    "Content-Type: text/html\nX-Test: injected",
    "Content-Type: text/html\0",
    "Content-Type: text/html\x7F",
    123,
    null,
    [],
];

foreach ($malformed as $index => $header) {
    check(
        'Reject malformed header ' . ($index + 1),
        $policy->filter([$header]) === null
    );
}

$repeated = [
    'Link: <https://example.com/first>',
    'Link: <https://example.com/second>',
];

check(
    'Preserve repeated headers',
    $policy->filter($repeated) === $repeated
);

$caseInsensitive = [
    'CONTENT-TYPE: text/html',
    'vary: ACCEPT-ENCODING',
];

check(
    'Accept case insensitive headers',
    $policy->filter($caseInsensitive) === $caseInsensitive
);

check(
    'Accept empty header collection at policy level',
    $policy->filter([]) === []
);

echo "\nPassed: {$passed}\n";
echo "Failed: {$failed}\n";

exit($failed > 0 ? 1 : 0);