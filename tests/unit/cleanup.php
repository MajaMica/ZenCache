<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Storage.php';
require_once __DIR__ . '/../../src/Cleanup.php';

use ZenCache\Storage;
use ZenCache\Cleanup;

$directory = sys_get_temp_dir() . '/zencache-cleanup-' . bin2hex(random_bytes(8));

if (!mkdir($directory, 0700)) {
    throw new RuntimeException('Cannot create test directory');
}

$passed = 0;
$failed = 0;
$lock = null;

$assert = function (bool $condition, string $message) use (
    &$passed,
    &$failed
): void {
    if ($condition) {
        $passed++;
        echo "PASS: {$message}\n";
    } else {
        $failed++;
        echo "FAIL: {$message}\n";
    }
};

$storage = new Storage($directory, 300, 4194304);
$cleanup = new Cleanup($directory, 300, $storage);

try {
    $fresh = $storage->key('fresh');
    $expired = $storage->key('expired');
    $locked = $storage->key('locked');

    $storage->write($fresh, 'fresh content');
    $storage->write($expired, 'expired content');
    $storage->write($locked, 'locked content');

    touch($directory . '/' . $expired . '.json', time() - 600);
    touch($directory . '/' . $locked . '.json', time() - 600);

    file_put_contents(
        $directory . '/generation',
        bin2hex(random_bytes(16))
    );

    file_put_contents(
        $directory . '/unknown.json',
        'unknown content'
    );

    file_put_contents(
        $directory . '/readme.txt',
        'protected content'
    );

    $lock = $storage->acquireLock($locked);

    $assert(
        $lock !== null,
        'Exclusive lock acquired'
    );

    $result = $cleanup->run();

    $assert(
        $result['scanned'] === 3,
        'Only valid cache records scanned'
    );

    $assert(
        $result['deleted'] === 1,
        'Expired record deleted'
    );

    $assert(
        $result['retained'] === 1,
        'Fresh record retained'
    );

    $assert(
        $result['locked'] === 1,
        'Locked record skipped'
    );

    $assert(
        $result['failed'] === 0,
        'No deletion failures'
    );

    $assert(
        $result['bytes_freed'] === strlen('expired content'),
        'Freed bytes calculated correctly'
    );

    $assert(
        is_file($directory . '/' . $fresh . '.json'),
        'Fresh file preserved'
    );

    $assert(
        !is_file($directory . '/' . $expired . '.json'),
        'Expired file physically removed'
    );

    $assert(
        is_file($directory . '/' . $locked . '.json'),
        'Locked file preserved'
    );

    $assert(
        is_file($directory . '/generation'),
        'Generation file preserved'
    );

    $assert(
        is_file($directory . '/unknown.json'),
        'Unknown JSON file preserved'
    );

    $assert(
        is_file($directory . '/readme.txt'),
        'Unrelated file preserved'
    );

    $assert(
        is_file(sprintf(
            '%s/slot-%02d.lock',
            $directory,
            hexdec(substr($expired, 0, 2)) % 64
        )),
        'Lock file preserved'
    );

    $storage->releaseLock($lock);
    $lock = null;

    $result = $cleanup->run();

    $assert(
        $result['deleted'] === 1,
        'Previously locked record deleted after release'
    );

    $assert(
        !is_file($directory . '/' . $locked . '.json'),
        'Previously locked file physically removed'
    );

    $result = $cleanup->run();

    $assert(
        $result['deleted'] === 0,
        'Repeated cleanup is safe'
    );

    $assert(
        $result['retained'] === 1,
        'Fresh record survives repeated cleanup'
    );

    $missingDirectory = $directory . '/missing';

    $missingStorage = new Storage(
        $missingDirectory,
        300,
        4194304
    );

    $missingCleanup = new Cleanup(
        $missingDirectory,
        300,
        $missingStorage
    );

    $result = $missingCleanup->run();

    $assert(
        $result['scanned'] === 0 &&
        $result['deleted'] === 0,
        'Missing storage handled safely'
    );
} finally {
    if ($lock !== null) {
        $storage->releaseLock($lock);
    }

    foreach (new FilesystemIterator($directory) as $file) {
        if ($file->isFile() || $file->isLink()) {
            unlink($file->getPathname());
        }
    }

    rmdir($directory);
}

echo "\nPassed: {$passed}\n";
echo "Failed: {$failed}\n";

exit($failed === 0 ? 0 : 1);