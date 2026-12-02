<?php

declare(strict_types=1);

use ZenCache\Response;

require_once __DIR__ . '/../../src/Response.php';

$config = require __DIR__ . '/../../config/default.php';

$html = '<!DOCTYPE html><html><head></head><body>ZenCache</body></html>';

$headers = [
    'Content-Type: text/html; charset=UTF-8',
    'Vary: Accept-Encoding',
];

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

function cacheable(
    array $config,
    int $status,
    array $headers,
    string $html
): bool {
    return (new Response(
        $config,
        $status,
        $headers,
        $html
    ))->isCacheable();
}

check(
    'Accept valid HTML response',
    cacheable($config, 200, $headers, $html)
);

foreach ([201, 204, 206, 301, 302, 304, 400, 401, 403, 404, 429, 500, 503] as $status) {
    check(
        "Reject HTTP {$status}",
        !cacheable($config, $status, $headers, $html)
    );
}

foreach ([
    'Set-Cookie: PHPSESSID=test',
    'Location: /login/',
    'Content-Range: bytes 0-100/200',
    'Content-Encoding: gzip',
    'WWW-Authenticate: Basic',
    'Refresh: 0; url=/login/',
] as $header) {
    check(
        "Reject header: {$header}",
        !cacheable(
            $config,
            200,
            array_merge($headers, [$header]),
            $html
        )
    );
}

foreach ([
    'private',
    'no-store',
    'no-cache',
    'public, no-store',
    'max-age=300, private',
] as $directive) {
    check(
        "Reject cache directive: {$directive}",
        !cacheable(
            $config,
            200,
            array_merge($headers, [
                "Cache-Control: {$directive}",
            ]),
            $html
        )
    );
}

foreach ([
    'Cookie',
    'Authorization',
    'Accept-Language',
    'User-Agent',
    '*',
    'Accept-Encoding, Cookie',
] as $vary) {
    check(
        "Reject Vary: {$vary}",
        !cacheable(
            $config,
            200,
            [
                'Content-Type: text/html',
                "Vary: {$vary}",
            ],
            $html
        )
    );
}

foreach ([
    'application/json',
    'application/xml',
    'text/plain',
    'text/html-invalid',
] as $contentType) {
    check(
        "Reject content type: {$contentType}",
        !cacheable(
            $config,
            200,
            ["Content-Type: {$contentType}"],
            $html
        )
    );
}

check(
    'Reject missing content type',
    !cacheable($config, 200, [], $html)
);

check(
    'Reject duplicate content type',
    !cacheable(
        $config,
        200,
        array_merge($headers, [
            'Content-Type: text/html',
        ]),
        $html
    )
);

check(
    'Reject malformed header',
    !cacheable(
        $config,
        200,
        array_merge($headers, ['InvalidHeader']),
        $html
    )
);

check(
    'Reject empty response',
    !cacheable($config, 200, $headers, '')
);

check(
    'Reject incomplete HTML',
    !cacheable(
        $config,
        200,
        $headers,
        '<html><body>Incomplete'
    )
);

check(
    'Reject content after closing HTML tag',
    !cacheable(
        $config,
        200,
        $headers,
        $html . 'Unexpected output'
    )
);

check(
    'Accept trailing whitespace',
    cacheable(
        $config,
        200,
        $headers,
        $html . "\n\n"
    )
);

check(
    'Reject oversized response',
    !cacheable(
        $config,
        200,
        $headers,
        '<html><body>' .
        str_repeat('a', $config['max_entry_size']) .
        '</body></html>'
    )
);

check(
    'Accept case insensitive headers',
    cacheable(
        $config,
        200,
        [
            'CONTENT-TYPE: TEXT/HTML',
            'VARY: ACCEPT-ENCODING',
        ],
        $html
    )
);

check(
    'Accept public cache directive',
    cacheable(
        $config,
        200,
        array_merge($headers, [
            'Cache-Control: public, max-age=300',
        ]),
        $html
    )
);

echo "\nPassed: {$passed}\n";
echo "Failed: {$failed}\n";

exit($failed > 0 ? 1 : 0);