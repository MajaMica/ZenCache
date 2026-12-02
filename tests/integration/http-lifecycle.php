<?php

declare(strict_types=1);

use ZenCache\Cache;
use ZenCache\Diagnostics;
use ZenCache\Request;
use ZenCache\Storage;
use ZenCache\Invalidation;
use ZenCache\CircuitBreaker;
use ZenCache\InvalidationCoordinator;

$engine = dirname(__DIR__, 2) . '/src';

foreach ([
    'Request',
    'Response',
    'Entry',
    'HeaderPolicy',
    'Storage',
    'Invalidation',
    'CircuitBreaker',
    'InvalidationCoordinator',
    'Diagnostics',
    'Cache'
] as $class) {
    require $engine . '/' . $class . '.php';
}

function doing_action(string $action): bool
{
    return $action === 'shutdown' && $GLOBALS['shutdown'];
}

$mode = trim($_SERVER['REQUEST_URI'], '/');

if (!in_array($mode, [
    'normal',
    'stale',
    'early',
    'flush',
    'clean',
    'cookie',
    'incomplete'
], true)) {
    http_response_code(404);
    exit;
}

$root = getenv('ZENCACHE_TEST_ROOT');

$config = require dirname(__DIR__, 2) . '/config/default.php';
$config['enabled'] = true;
$config['diagnostics'] = true;
$config['storage'] = $root . '/' . $mode . '/cache';
$config['control_storage'] = $root . '/' . $mode . '/control';
$config['allowed_hosts'] = ['localhost'];
$config['allowed_cookies'] = [
    'pll_language' => ['en'],
];

foreach (['storage', 'control_storage'] as $name) {
    if (!is_dir($config[$name])) {
        mkdir($config[$name], 0700, true);
    }
}

$storage = new Storage(
    $config['storage'],
    $config['ttl'],
    $config['max_record_size']
);

$invalidation = new Invalidation($config['storage']);
$breaker = new CircuitBreaker($config['control_storage']);
$coordinator = new InvalidationCoordinator($breaker, $invalidation);

if ($invalidation->generation() === null) {
    if (!$coordinator->invalidate()) {
        http_response_code(500);
        exit;
    }
}

$server = $_SERVER;
$server['HTTPS'] = 'on';
$server['HTTP_HOST'] = 'localhost';
$server['REQUEST_URI'] = '/';
$server['QUERY_STRING'] = '';

$GLOBALS['shutdown'] = false;

header('Content-Type: text/html; charset=UTF-8');
http_response_code(200);

$request = new Request($config, $server, $_COOKIE);

$diagnostics = new Diagnostics($config['diagnostics']);

$diagnostics->start('total');

$cache = new Cache(
    $config,
    $request,
    $storage,
    $invalidation,
    $breaker,
    $diagnostics
);

$cache->run();

$html = '<html><body>ZenCache integration</body></html>';

if ($mode === 'stale') {
    if (!$coordinator->invalidate()) {
        http_response_code(500);
        exit;
    }
}

if ($mode === 'cookie') {
    header('Set-Cookie: test=1');
}

if ($mode === 'early') {
    echo $html;
    ob_end_flush();
    exit;
}

if ($mode === 'flush') {
    echo '<html><body>';
    ob_flush();
    echo 'ZenCache integration</body></html>';
} elseif ($mode === 'clean') {
    echo 'Discarded output';
    ob_clean();
    echo $html;
} elseif ($mode === 'incomplete') {
    echo '<html><body>Incomplete';
} else {
    echo $html;
}

$GLOBALS['shutdown'] = true;

ob_end_flush();