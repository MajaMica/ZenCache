<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2)
    . '/src/Diagnostics.php';

use ZenCache\Diagnostics;

$passed = 0;
$failed = 0;

function check(bool $condition, string $name): void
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

$disabled = new Diagnostics(false);

check(!$disabled->isEnabled(), 'Diagnostics disabled');

$disabled->start('request');
$disabled->stop('request');

check($disabled->measurements() === [], 'Disabled measurements empty');
check($disabled->serverTiming() === '', 'Disabled timing empty');

$diagnostics = new Diagnostics(true);

check($diagnostics->isEnabled(), 'Diagnostics enabled');
check($diagnostics->measurements() === [], 'Initial measurements empty');
check($diagnostics->serverTiming() === '', 'Initial timing empty');

$diagnostics->start('unknown');
$diagnostics->stop('unknown');

check($diagnostics->measurements() === [], 'Unknown metric rejected');

$diagnostics->stop('storage');

check($diagnostics->measurements() === [], 'Stop without start ignored');

$diagnostics->start('request');

check($diagnostics->measurements() === [], 'Unfinished measurement excluded');

usleep(10000);

$diagnostics->stop('request');

$first = $diagnostics->measurements()['request'];

check($first > 0, 'Positive duration');
check($first >= 10, 'Duration converted to milliseconds');

$diagnostics->stop('request');

check(
    $diagnostics->measurements()['request'] === $first,
    'Repeated stop ignored'
);

$diagnostics->start('request');
usleep(10000);
$diagnostics->stop('request');

$second = $diagnostics->measurements()['request'];

check($second > $first, 'Repeated measurements accumulated');
check($second >= 20, 'Accumulated milliseconds');

$diagnostics->start('storage');
usleep(10000);
$diagnostics->start('storage');
usleep(10000);
$diagnostics->stop('storage');

check(
    $diagnostics->measurements()['storage'] >= 20,
    'Duplicate start preserves original timestamp'
);

$diagnostics->start('total');
$diagnostics->start('validation');
usleep(1000);
$diagnostics->stop('validation');
$diagnostics->stop('total');

$measurements = $diagnostics->measurements();

check(isset($measurements['validation']), 'Nested metric recorded');
check(isset($measurements['total']), 'Total metric recorded');

check(
    $measurements['total'] >= $measurements['validation'],
    'Total includes nested measurement'
);

$timing = $diagnostics->serverTiming();

check(
    preg_match('/zen_request;dur=\d+\.\d{3}/', $timing) === 1,
    'Request timing format valid'
);

check(
    preg_match('/zen_storage;dur=\d+\.\d{3}/', $timing) === 1,
    'Storage timing format valid'
);

check(
    str_contains($timing, 'zen_validation;dur='),
    'Validation timing included'
);

check(
    str_contains($timing, 'zen_total;dur='),
    'Total timing included'
);

check(
    !str_contains($timing, 'unknown'),
    'Unknown metric excluded from header'
);

check(
    count(explode(', ', $timing)) === count($measurements),
    'Header contains all completed measurements'
);

$independent = new Diagnostics(true);

check(
    $independent->measurements() === [],
    'Instances maintain independent state'
);

echo "\nPassed: {$passed}\n";
echo "Failed: {$failed}\n";

exit($failed === 0 ? 0 : 1);
