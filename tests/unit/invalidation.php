<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Invalidation.php';
require_once __DIR__ . '/../../src/Storage.php';

use ZenCache\Invalidation;
use ZenCache\Storage;

$directory = sys_get_temp_dir()
    . '/zencache-test-'
    . bin2hex(random_bytes(8));

if (!mkdir($directory, 0700)) {
    throw new RuntimeException('Cannot create test directory');
}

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

try {
    $invalidation = new Invalidation($directory);
    $storage = new Storage($directory, 300, 1024);

    check(
        $invalidation->generation() === null,
        'Missing generation'
    );

    check(
        $invalidation->invalidate(),
        'Initialize generation'
    );

    $first = $invalidation->generation();

    check(
        is_string($first) &&
        preg_match('/\A[a-f0-9]{32}\z/', $first) === 1,
        'Valid generation format'
    );

    check(
        $invalidation->generation() === $first,
        'Stable generation'
    );

    $oldKey = $storage->key('homepage|' . $first);

    check(
        $storage->write($oldKey, '<html>Old content</html>'),
        'Write initial cache entry'
    );

    check(
        $invalidation->invalidate(),
        'Rotate generation'
    );

    $second = $invalidation->generation();

    check(
        $second !== null && $first !== $second,
        'Generation changed'
    );

    $newKey = $storage->key('homepage|' . $second);

    check(
        $oldKey !== $newKey,
        'Cache identity changed'
    );

    check(
        $storage->read($newKey) === null,
        'New generation cache miss'
    );

    check(
        $storage->write($oldKey, '<html>Stale content</html>'),
        'Simulate delayed stale writer'
    );

    check(
        $storage->read($newKey) === null,
        'Stale writer cannot populate new generation'
    );

    check(
        $storage->write($newKey, '<html>Fresh content</html>'),
        'Write new generation content'
    );

    check(
        $storage->read($newKey) === '<html>Fresh content</html>',
        'Read new generation content'
    );

    file_put_contents($directory . '/generation', 'invalid');

    check(
        $invalidation->generation() === null,
        'Reject corrupted generation'
    );

    check(
        $invalidation->invalidate(),
        'Recover corrupted generation'
    );

    check(
        $invalidation->generation() !== null,
        'Recovered generation is valid'
    );

    $unavailable = new Invalidation(
        $directory . '/missing'
    );

    check(
        !$unavailable->invalidate(),
        'Reject unavailable storage'
    );

    check(
        $unavailable->generation() === null,
        'Unavailable generation returns null'
    );
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) {
        unlink($file);
    }

    rmdir($directory);
}

echo "\nPassed: {$passed}\n";
echo "Failed: {$failed}\n";

exit($failed > 0 ? 1 : 0);