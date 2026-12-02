<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/Storage.php';

use ZenCache\Storage;

function check(bool $condition, string $name): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $name);
    }

    echo 'PASS: ' . $name . PHP_EOL;
}

$directory = sys_get_temp_dir() . '/zencache-test-' . bin2hex(random_bytes(8));

if (!mkdir($directory, 0700)) {
    throw new RuntimeException('Cannot create test directory');
}

$storage = new Storage($directory, 300, 1024);
$key = $storage->key('https://example.com/');
$html = '<html><body>ZenCache</body></html>';

$lock = null;
$secondLock = null;

try {
    check($storage->isAvailable(), 'Storage available');

    check(strlen($key) === 64, 'SHA-256 key');

    check($storage->read($key) === null, 'Cache miss');

    check($storage->write($key, $html), 'Atomic write');

    check($storage->read($key) === $html, 'Cache hit');

    check(!$storage->write($key, ''), 'Reject empty content');

    check(
        !$storage->write($key, str_repeat('x', 1025)),
        'Reject oversized content'
    );

    check(
        $storage->read($key) === $html,
        'Preserve existing entry after rejected write'
    );

    $lock = $storage->acquireLock($key);

    check(is_resource($lock), 'Acquire exclusive lock');

    $secondLock = $storage->acquireLock($key);

    check($secondLock === null, 'Reject concurrent lock');

    $storage->releaseLock($lock);
    $lock = null;

    $lock = $storage->acquireLock($key);

    check(is_resource($lock), 'Reacquire released lock');

    $storage->releaseLock($lock);
    $lock = null;

    check(
        touch($directory . '/' . $key . '.json', time() - 301),
        'Simulate expiration'
    );

    check($storage->read($key) === null, 'Expired cache miss');

    check($storage->delete($key), 'Delete cache entry');

    check($storage->read($key) === null, 'Deleted cache miss');

    $invalidKeyRejected = false;

    try {
        $storage->read('../invalid');
    } catch (InvalidArgumentException) {
        $invalidKeyRejected = true;
    }

    check($invalidKeyRejected, 'Reject invalid cache key');


    $firstKey = '00' . str_repeat('a', 62);
    $collisionKey = '40' . str_repeat('b', 62);
    $independentKey = '01' . str_repeat('c', 62);

    $lock = $storage->acquireLock($firstKey);

    check(is_resource($lock), 'Acquire striped lock');

    check(
        is_file($directory . '/slot-00.lock'),
        'Deterministic slot mapping'
    );

    clearstatcache(true, $directory . '/slot-00.lock');

    check(
        (fileperms($directory . '/slot-00.lock') & 0777) === 0600,
        'Slot file permissions'
    );

    $secondLock = $storage->acquireLock($collisionKey);

    check(
        $secondLock === null,
        'Colliding keys share exclusive lock'
    );

    $secondLock = $storage->acquireLock($independentKey);

    check(
        is_resource($secondLock),
        'Independent slots operate concurrently'
    );

    $storage->releaseLock($secondLock);
    $secondLock = null;

    $storage->releaseLock($lock);
    $lock = null;

    $lock = $storage->acquireLock($collisionKey);

    check(
        is_resource($lock),
        'Colliding key acquires released slot'
    );

    $storage->releaseLock($lock);
    $lock = null;

    check(
        is_file($directory . '/slot-00.lock'),
        'Slot file persists after release'
    );

    $allSlotsAvailable = true;

    for ($i = 0; $i < 256; $i++) {
        $generatedKey = sprintf('%02x', $i)
            . str_repeat('d', 62);

        $lock = $storage->acquireLock($generatedKey);

        if (!is_resource($lock)) {
            $allSlotsAvailable = false;
            break;
        }

        $storage->releaseLock($lock);
        $lock = null;
    }

    check(
        $allSlotsAvailable,
        'All 256 byte prefixes acquire a slot'
    );

    check(
        count(glob($directory . '/slot-*.lock') ?: []) === 64,
        'Storage lock count bounded to 64'
    );

    check(
        count(glob($directory . '/*.json.lock') ?: []) === 0,
        'No per-key lock files created'
    );

    $invalidLockKeyRejected = false;

    try {
        $storage->acquireLock('../invalid');
    } catch (InvalidArgumentException) {
        $invalidLockKeyRejected = true;
    }

    check(
        $invalidLockKeyRejected,
        'Reject invalid lock key'
    );

    $unavailableStorage = new Storage(
        $directory . '/missing',
        300,
        1024
    );

    check(
        $unavailableStorage->acquireLock($key) === null,
        'Reject lock without storage'
    );

    echo PHP_EOL . 'All storage tests passed.' . PHP_EOL;
} finally {
    $storage->releaseLock($lock);
    $storage->releaseLock($secondLock);

    foreach (glob($directory . '/*') ?: [] as $file) {
        unlink($file);
    }

    rmdir($directory);
}
