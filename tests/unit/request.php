<?php

declare(strict_types=1);

use ZenCache\Request;

require_once __DIR__ . '/../../src/Request.php';

$config = require __DIR__ . '/../../config/default.php';

$config['enabled'] = true;
$config['allowed_cookies'] = [
    'pll_language' => ['en'],
];

$server = [
    'REQUEST_METHOD' => 'GET',
    'HTTP_HOST' => 'example.com',
    'REQUEST_URI' => '/',
    'QUERY_STRING' => '',
    'HTTPS' => 'on',
    'HTTP_COOKIE' => 'pll_language=en',
];

$cookies = [
    'pll_language' => 'en',
];

$passed = 0;
$failed = 0;

function check(
    string $name,
    bool $condition
): void {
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
    array $server,
    array $cookies
): bool {
    return (new Request(
        $config,
        $server,
        $cookies
    ))->isCacheable();
}

check(
    'Valid anonymous HTTPS request',
    cacheable($config, $server, $cookies)
);

check(
    'Reject disabled engine',
    !cacheable(
        array_replace($config, ['enabled' => false]),
        $server,
        $cookies
    )
);

foreach (['POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'] as $method) {
    check(
        "Reject {$method} request",
        !cacheable(
            $config,
            array_replace($server, [
                'REQUEST_METHOD' => $method,
            ]),
            $cookies
        )
    );
}

foreach (['off', '', '0'] as $https) {
    check(
        "Reject HTTPS value: '{$https}'",
        !cacheable(
            $config,
            array_replace($server, ['HTTPS' => $https]),
            $cookies
        )
    );
}

check(
    'Reject missing HTTPS',
    !cacheable(
        $config,
        array_diff_key($server, ['HTTPS' => true]),
        $cookies
    )
);

check(
    'Reject untrusted forwarded protocol',
    !cacheable(
        $config,
        array_replace($server, [
            'HTTPS' => 'off',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]),
        $cookies
    )
);

check(
    'Accept HTTPS numeric flag',
    cacheable(
        $config,
        array_replace($server, ['HTTPS' => '1']),
        $cookies
    )
);

check(
    'Reject unknown host',
    !cacheable(
        $config,
        array_replace($server, [
            'HTTP_HOST' => 'unknown.example.com',
        ]),
        $cookies
    )
);

check(
    'Accept case insensitive host',
    cacheable(
        $config,
        array_replace($server, [
            'HTTP_HOST' => 'EXAMPLE.COM',
        ]),
        $cookies
    )
);

foreach ([
    '/wp-admin/',
    '/wp-login.php',
    '/wp-json/',
    '/cart/',
    '/checkout/',
    '/my-account/',
    '/ru/',
    '/?preview=true',
] as $path) {
    check(
        "Reject path: {$path}",
        !cacheable(
            $config,
            array_replace($server, [
                'REQUEST_URI' => $path,
            ]),
            $cookies
        )
    );
}

check(
    'Reject query string',
    !cacheable(
        $config,
        array_replace($server, [
            'QUERY_STRING' => 'preview=true',
        ]),
        $cookies
    )
);

check(
    'Reject AJAX request',
    !cacheable(
        $config,
        array_replace($server, [
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]),
        $cookies
    )
);

foreach ([
    'HTTP_AUTHORIZATION',
    'REDIRECT_HTTP_AUTHORIZATION',
    'PHP_AUTH_USER',
    'PHP_AUTH_PW',
    'HTTP_RANGE',
    'HTTP_IF_RANGE',
    'HTTP_IF_NONE_MATCH',
    'HTTP_IF_MODIFIED_SINCE',
    'HTTP_IF_MATCH',
    'HTTP_IF_UNMODIFIED_SINCE',
] as $header) {
    check(
        "Reject header: {$header}",
        !cacheable(
            $config,
            array_replace($server, [
                $header => 'test',
            ]),
            $cookies
        )
    );
}

check(
    'Accept empty server authorization header',
    cacheable(
        $config,
        array_replace($server, [
            'HTTP_AUTHORIZATION' => '',
        ]),
        $cookies
    )
);

foreach (['0', 'Bearer test', 'Basic test', ' '] as $authorization) {
    check(
        "Reject authorization value: '{$authorization}'",
        !cacheable(
            $config,
            array_replace($server, [
                'HTTP_AUTHORIZATION' => $authorization,
            ]),
            $cookies
        )
    );
}

check(
    'Reject missing language cookie',
    !cacheable($config, $server, [])
);

check(
    'Reject unsupported language',
    !cacheable(
        $config,
        $server,
        ['pll_language' => 'ru']
    )
);

check(
    'Reject malformed language cookie',
    !cacheable(
        $config,
        $server,
        ['pll_language' => ['en']]
    )
);

foreach ([
    'wordpress_logged_in_test',
    'wordpress_sec_test',
    'wp_woocommerce_session_test',
    'woocommerce_items_in_cart',
    'woocommerce_cart_hash',
    'PHPSESSID',
    'unknown_cookie',
] as $cookie) {
    check(
        "Reject cookie: {$cookie}",
        !cacheable(
            $config,
            $server,
            array_replace($cookies, [
                $cookie => 'test',
            ])
        )
    );
}
foreach ([
    '',
    'pll_language=ru',
    'pll_language=en; pll_language=ru',
    'pll_language=en; pll_language=en',
    'pll_language=en; PHPSESSID=test',
    'pll.language=en',
    'pll_language=%65n',
    'pll_language[]=en',
] as $rawCookie) {
    check(
        "Reject raw cookie: '{$rawCookie}'",
        !cacheable(
            $config,
            array_replace($server, [
                'HTTP_COOKIE' => $rawCookie,
            ]),
            $cookies
        )
    );
}

check(
    'Reject missing raw cookie header',
    !cacheable(
        $config,
        array_diff_key($server, [
            'HTTP_COOKIE' => true,
        ]),
        $cookies
    )
);

$anonymousConfig = array_replace($config, [
    'allowed_cookies' => [],
]);

$anonymousServer = array_diff_key($server, [
    'HTTP_COOKIE' => true,
]);

check(
    'Accept anonymous request without cookies',
    cacheable($anonymousConfig, $anonymousServer, [])
);

check(
    'Accept empty raw cookie header',
    cacheable(
        $anonymousConfig,
        array_replace($anonymousServer, ['HTTP_COOKIE' => '']),
        []
    )
);

check(
    'Reject cookies under anonymous policy',
    !cacheable($anonymousConfig, $server, $cookies)
);

check(
    'Reject raw cookie without parsed cookie',
    !cacheable($anonymousConfig, $server, [])
);

check(
    'Reject parsed cookie without raw cookie',
    !cacheable($anonymousConfig, $anonymousServer, $cookies)
);

$variantConfig = array_replace($config, [
    'allowed_cookies' => [
        'language' => ['en', 'de'],
    ],
]);

$english = new Request(
    $variantConfig,
    array_replace($server, ['HTTP_COOKIE' => 'language=en']),
    ['language' => 'en']
);

$german = new Request(
    $variantConfig,
    array_replace($server, ['HTTP_COOKIE' => 'language=de']),
    ['language' => 'de']
);

$anonymous = new Request(
    $anonymousConfig,
    $anonymousServer,
    []
);

check(
    'Accept configured English variant',
    $english->isCacheable()
);

check(
    'Accept configured German variant',
    $german->isCacheable()
);

check(
    'Distinct identities for language variants',
    $english->cookieIdentity() !== null &&
    $german->cookieIdentity() !== null &&
    $english->cookieIdentity() !== $german->cookieIdentity()
);

check(
    'Distinct anonymous and cookie identities',
    $anonymous->cookieIdentity() !== null &&
    $anonymous->cookieIdentity() !== $english->cookieIdentity()
);

check(
    'Deterministic cookie identity',
    $english->cookieIdentity() === hash('sha256', 'language=en')
);

check(
    'Reject raw and parsed variant mismatch',
    !cacheable(
        $variantConfig,
        array_replace($server, ['HTTP_COOKIE' => 'language=en']),
        ['language' => 'de']
    )
);

check(
    'Reject unconfigured variant',
    !cacheable(
        $variantConfig,
        array_replace($server, ['HTTP_COOKIE' => 'language=fr']),
        ['language' => 'fr']
    )
);

foreach ([
    null,
    'invalid',
    ['language' => []],
    ['language' => 'en'],
    ['language' => [123]],
    ['language' => ['en;test']],
    ['language' => ['en'], 'region' => ['eu']],
    ['language.name' => ['en']],
] as $invalidPolicy) {
    check(
        'Reject invalid cookie policy: ' . json_encode($invalidPolicy),
        !cacheable(
            array_replace($config, [
                'allowed_cookies' => $invalidPolicy,
            ]),
            array_replace($server, ['HTTP_COOKIE' => 'language=en']),
            ['language' => 'en']
        )
    );
}

echo "\nPassed: {$passed}\n";
echo "Failed: {$failed}\n";

exit($failed > 0 ? 1 : 0);