<?php

declare(strict_types=1);

use ZenCache\StoragePolicy;

require dirname(__DIR__, 2) . '/src/StoragePolicy.php';

$root = sys_get_temp_dir() . '/zencache-policy-' . bin2hex(random_bytes(8));

mkdir($root, 0700);

$directories = [
    'public',
    'public/cache',
    'public/control',
    'public-backup',
    'private',
    'private/cache',
    'private/control',
    'private/cache/nested',
];

foreach ($directories as $directory) {
    mkdir($root . '/' . $directory, 0700);
}

$public = $root . '/public';
$storage = $root . '/private/cache';
$control = $root . '/private/control';

symlink($public . '/cache', $root . '/public-link');
symlink($storage, $root . '/private-link');

file_put_contents($root . '/file.txt', 'test');

$passed = 0;
$failed = 0;

$test = function (
    string $name,
    mixed $cachePath,
    mixed $controlPath,
    array $roots,
    bool $expected
) use (&$passed, &$failed): void {
    $actual = StoragePolicy::validate([
        'storage' => $cachePath,
        'control_storage' => $controlPath,
    ], $roots);

    if ($actual === $expected) {
        $passed++;
        echo "PASS: {$name}\n";
        return;
    }

    $failed++;
    echo "FAIL: {$name}\n";
};

try {
    $test('Valid private directories', $storage, $control, [$public], true);
    $test('Empty storage', '', $control, [$public], false);
    $test('Empty control', $storage, '', [$public], false);
    $test('Null storage', null, $control, [$public], false);
    $test('Null control', $storage, null, [$public], false);
    $test('Invalid storage type', 123, $control, [$public], false);
    $test('Relative storage', 'private/cache', $control, [$public], false);
    $test('Relative control', $storage, 'private/control', [$public], false);
    $test('Missing storage', $root . '/missing', $control, [$public], false);
    $test('Missing control', $storage, $root . '/missing', [$public], false);
    $test('Identical directories', $storage, $storage, [$public], false);
    $test('Nested control', $storage, $storage . '/nested', [$public], false);
    $test('Nested storage', $storage . '/nested', $storage, [$public], false);
    $test('Public storage', $public . '/cache', $control, [$public], false);
    $test('Public control', $storage, $public . '/control', [$public], false);
    $test('Storage equals public root', $public, $control, [$public], false);
    $test('Storage contains public root', $root, $control, [$public], false);
    $test('Filesystem root', '/', $control, [$public], false);
    $test('File instead of directory', $root . '/file.txt', $control, [$public], false);
    $test('No public roots', $storage, $control, [], false);
    $test('Missing public root', $storage, $control, [$root . '/missing'], false);
    $test('Relative public root', $storage, $control, ['public'], false);
    $test('Invalid public root type', $storage, $control, [123], false);
    $test('Public symlink target', $root . '/public-link', $control, [$public], false);
    $test('Private symlink target', $root . '/private-link', $control, [$public], true);
    $test('Symlink directory collision', $storage, $root . '/private-link', [$public], false);
    $test('Canonical path collision', $storage, $storage . '/../cache', [$public], false);
    $test('Trailing slash', $storage . '/', $control . '/', [$public], true);
    $test('Similar directory prefix', $root . '/public-backup', $control, [$public], true);
    $test('Multiple public roots', $storage, $control, [$public, $root . '/private'], false);
    $test('Null byte in storage', $storage . "\0", $control, [$public], false);

    $test('Null byte in public root', $storage, $control, [$public . "\0"], false);

    chmod($storage, 0500);
    clearstatcache(true);

    if (!is_writable($storage)) {
        $test('Non-writable storage', $storage, $control, [$public], false);
    } else {
        echo "SKIP: Permission test unavailable\n";
    }

    chmod($storage, 0700);
} finally {
    chmod($storage, 0700);

    unlink($root . '/public-link');
    unlink($root . '/private-link');
    unlink($root . '/file.txt');

    foreach (array_reverse($directories) as $directory) {
        rmdir($root . '/' . $directory);
    }

    rmdir($root);
}

echo "\nStoragePolicy tests\n";
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";

exit($failed === 0 ? 0 : 1);
