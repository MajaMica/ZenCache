<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Invalidation.php';

use ZenCache\Invalidation;

$directory = sys_get_temp_dir()
    . '/zencache-revocation-test-'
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

    $generationPath = $directory . '/generation';

    check(
        $invalidation->generation() === null,
        'Initial generation is missing'
    );

    check(
        $invalidation->revoke(),
        'Revocation without generation succeeds'
    );

    check(
        $invalidation->invalidate(),
        'Create active generation'
    );

    $firstGeneration = $invalidation->generation();

    check(
        $firstGeneration !== null,
        'Active generation is valid'
    );

    check(
        $invalidation->revoke(),
        'Revoke active generation'
    );

    check(
        $invalidation->generation() === null,
        'Revoked generation is unavailable'
    );

    check(
        !file_exists($generationPath),
        'Generation file removed'
    );

    $second = new Invalidation($directory);

    check(
        $second->generation() === null,
        'Revocation visible across instances'
    );

    check(
        $invalidation->revoke(),
        'Repeated revocation succeeds'
    );

    check(
        $invalidation->invalidate(),
        'Recover after revocation'
    );

    $secondGeneration = $invalidation->generation();

    check(
        $secondGeneration !== null &&
        $secondGeneration !== $firstGeneration,
        'Recovery creates distinct generation'
    );

    check(
        $second->generation() === $secondGeneration,
        'Recovered generation visible across instances'
    );

    file_put_contents(
        $generationPath,
        'invalid-generation'
    );

    check(
        $invalidation->generation() === null,
        'Corrupted generation rejected'
    );

    check(
        $invalidation->revoke(),
        'Revoke corrupted generation'
    );

    check(
        !file_exists($generationPath),
        'Corrupted generation removed'
    );

    $unavailable = new Invalidation(
        $directory . '/missing'
    );

    check(
        !$unavailable->revoke(),
        'Reject revocation without storage'
    );

    mkdir($generationPath, 0700);

    check(
        !$invalidation->revoke(),
        'Reject directory instead of generation file'
    );

    check(
        is_dir($generationPath),
        'Obstructing directory preserved'
    );

    rmdir($generationPath);

    $target = $directory . '/protected';

    file_put_contents($target, 'protected-content');

    if (!symlink($target, $generationPath)) {
        throw new RuntimeException('Cannot create test symlink');
    }

    check(
        !$invalidation->revoke(),
        'Reject symbolic link'
    );

    check(
        is_link($generationPath),
        'Symbolic link preserved'
    );

    check(
        file_get_contents($target) === 'protected-content',
        'Symbolic link target remains unchanged'
    );

    unlink($generationPath);
    unlink($target);

    check(
        $invalidation->invalidate(),
        'Recover after filesystem obstruction'
    );

    check(
        $invalidation->generation() !== null,
        'Final generation is valid'
    );

    check(
        $invalidation->revoke(),
        'Final revocation succeeds'
    );

    check(
        $invalidation->generation() === null,
        'Final generation is unavailable'
    );

    check(
        glob($directory . '/*') === [],
        'Storage contains no residual files'
    );
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) {
        if (is_dir($file) && !is_link($file)) {
            rmdir($file);
        } else {
            unlink($file);
        }
    }

    rmdir($directory);
}

echo "\nPassed: {$passed}\n";
echo "Failed: {$failed}\n";

exit($failed > 0 ? 1 : 0);