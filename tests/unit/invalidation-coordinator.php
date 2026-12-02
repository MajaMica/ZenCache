<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/CircuitBreaker.php';
require_once __DIR__ . '/../../src/Invalidation.php';
require_once __DIR__ . '/../../src/InvalidationCoordinator.php';

use ZenCache\CircuitBreaker;
use ZenCache\Invalidation;
use ZenCache\InvalidationCoordinator;

$directory = sys_get_temp_dir()
    . '/zencache-coordinator-test-'
    . bin2hex(random_bytes(8));

$storage = $directory . '/storage';
$control = $directory . '/control';

if (
    !mkdir($directory, 0700) ||
    !mkdir($storage, 0700) ||
    !mkdir($control, 0700)
) {
    throw new RuntimeException('Cannot create test directories');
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

function removeDirectory(string $directory): void
{
    foreach (glob($directory . '/*') ?: [] as $file) {
        if (is_dir($file) && !is_link($file)) {
            removeDirectory($file);
        } else {
            unlink($file);
        }
    }

    rmdir($directory);
}

try {
    $breaker = new CircuitBreaker($control);

    $invalidation = new Invalidation($storage);

    $coordinator = new InvalidationCoordinator(
        $breaker,
        $invalidation
    );

    check(
        !$breaker->isOperational(),
        'Initial circuit is suspended'
    );

    check(
        $invalidation->generation() === null,
        'Initial generation is missing'
    );

    check(
        $coordinator->invalidate(),
        'Initialize through coordinator'
    );

    check(
        $breaker->isOperational(),
        'Successful initialization resumes cache'
    );

    $firstGeneration = $invalidation->generation();

    check(
        $firstGeneration !== null,
        'Initial generation created'
    );

    check(
        $coordinator->invalidate(),
        'Coordinated invalidation succeeds'
    );

    $secondGeneration = $invalidation->generation();

    check(
        $secondGeneration !== null &&
        $secondGeneration !== $firstGeneration,
        'Generation rotated successfully'
    );

    check(
        $breaker->isOperational(),
        'Circuit remains operational after invalidation'
    );

    $lock = $breaker->acquireLock();

    check(
        is_resource($lock),
        'Successful invalidation releases lock'
    );

    $breaker->releaseLock($lock);

    $generations = [];

    for ($i = 0; $i < 5; $i++) {
        check(
            $coordinator->invalidate(),
            'Repeated invalidation ' . ($i + 1)
        );

        $generations[] = $invalidation->generation();
    }

    check(
        !in_array(null, $generations, true) &&
        count(array_unique($generations)) === 5,
        'Repeated invalidations produce unique generations'
    );

    check(
        $breaker->isOperational(),
        'Repeated invalidations preserve operational state'
    );

    $previousGeneration = $invalidation->generation();

    $unavailableInvalidation = new Invalidation(
        $directory . '/missing-storage'
    );

    $failingCoordinator = new InvalidationCoordinator(
        $breaker,
        $unavailableInvalidation
    );

    check(
        !$failingCoordinator->invalidate(),
        'Reject invalidation without storage'
    );

    check(
        !$breaker->isOperational(),
        'Failed invalidation leaves circuit suspended'
    );

    check(
        $invalidation->generation() === $previousGeneration,
        'Separate storage remains unchanged'
    );

    check(
        $unavailableInvalidation->generation() === null,
        'Unavailable storage has no readable generation'
    );

    $lock = $breaker->acquireLock();

    check(
        is_resource($lock),
        'Failed invalidation releases lock'
    );

    $breaker->releaseLock($lock);

    check(
        $coordinator->invalidate(),
        'Recover after failed invalidation'
    );

    check(
        $breaker->isOperational(),
        'Recovery resumes cache'
    );

    $recoveredGeneration = $invalidation->generation();

    check(
        $recoveredGeneration !== null &&
        $recoveredGeneration !== $previousGeneration,
        'Recovery rotates generation before resuming'
    );

    $unavailableBreaker = new CircuitBreaker(
        $directory . '/missing-control'
    );

    $unavailableCoordinator = new InvalidationCoordinator(
        $unavailableBreaker,
        $invalidation
    );

    check(
        !$unavailableCoordinator->invalidate(),
        'Reject invalidation without control storage'
    );

    check(
        !$unavailableBreaker->isOperational(),
        'Unavailable control storage rejects cache usage'
    );

    check(
        $invalidation->generation() === null,
        'Unavailable control storage revokes active generation'
    );

    check(
        !file_exists($storage . '/generation'),
        'Emergency revocation removes generation file'
    );

    check(
        $coordinator->invalidate(),
        'Recover after unavailable control storage'
    );

    check(
        $breaker->isOperational(),
        'Recovery restores operational circuit'
    );

    $newGeneration = $invalidation->generation();

    check(
        $newGeneration !== null &&
        $newGeneration !== $recoveredGeneration,
        'Recovery creates fresh generation after emergency revocation'
    );

    $recoveredGeneration = $newGeneration;

    $statePath = $control . '/state';

    $generationPath = $storage . '/generation';

    unlink($statePath);
    mkdir($statePath, 0700);

    check(
        !$coordinator->invalidate(),
        'Reject invalidation when suspension fails'
    );

    check(
        !$breaker->isOperational(),
        'Obstructed state rejects cache usage'
    );

    check(
        $invalidation->generation() === null,
        'Failed suspension revokes active generation'
    );

    check(
        !file_exists($generationPath),
        'Revoked generation file removed'
    );

    $secondInvalidation = new Invalidation($storage);

    check(
        $secondInvalidation->generation() === null,
        'Revocation visible across instances'
    );

    $lock = $breaker->acquireLock();

    check(
        is_resource($lock),
        'Failed suspension releases lock'
    );

    $breaker->releaseLock($lock);

    check(
        !$coordinator->invalidate(),
        'Repeated suspension failure remains safe'
    );

    check(
        $invalidation->generation() === null,
        'Repeated failure does not restore generation'
    );

    rmdir($statePath);

    check(
        $coordinator->invalidate(),
        'Recover after control state obstruction'
    );

    check(
        $breaker->isOperational(),
        'Circuit operational after recovery'
    );

    $finalGeneration = $invalidation->generation();

    check(
        $finalGeneration !== null &&
        $finalGeneration !== $recoveredGeneration,
        'Recovery creates distinct generation'
    );

    unlink($generationPath);
    mkdir($generationPath, 0700);

    check(
        !$coordinator->invalidate(),
        'Reject obstructed generation storage'
    );

    check(
        !$breaker->isOperational(),
        'Generation write failure suspends cache'
    );

    check(
        $invalidation->generation() === null,
        'Obstructed generation is unavailable'
    );

    check(
        is_dir($generationPath),
        'Generation obstruction preserved'
    );

    $lock = $breaker->acquireLock();

    check(
        is_resource($lock),
        'Generation write failure releases lock'
    );

    $breaker->releaseLock($lock);

    rmdir($generationPath);

    check(
        $coordinator->invalidate(),
        'Recover after generation obstruction'
    );

    check(
        $breaker->isOperational(),
        'Final circuit is operational'
    );

    $lastGeneration = $invalidation->generation();

    check(
        $lastGeneration !== null &&
        $lastGeneration !== $finalGeneration,
        'Final recovery creates fresh generation'
    );
} finally {
    removeDirectory($directory);
}

echo "\nPassed: {$passed}\n";
echo "Failed: {$failed}\n";

exit($failed > 0 ? 1 : 0);