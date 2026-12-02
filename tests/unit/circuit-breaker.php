<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/CircuitBreaker.php';

use ZenCache\CircuitBreaker;

$directory = sys_get_temp_dir()
    . '/zencache-control-test-'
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
    $breaker = new CircuitBreaker($directory);

    $statePath = $directory . '/state';

    check(
        $breaker->isAvailable(),
        'Control storage available'
    );

    check(
        !$breaker->isOperational(),
        'Missing state defaults to suspended'
    );

    check(
        $breaker->resume(),
        'Initialize operational state'
    );

    check(
        $breaker->isOperational(),
        'Closed circuit is operational'
    );

    check(
        file_get_contents($statePath) === 'closed',
        'Closed state persisted'
    );

    check(
        (fileperms($statePath) & 0777) === 0600,
        'State file permissions'
    );

    check(
        $breaker->suspend(),
        'Suspend cache'
    );

    check(
        !$breaker->isOperational(),
        'Open circuit rejects cache usage'
    );

    check(
        file_get_contents($statePath) === 'open',
        'Open state persisted'
    );

    $second = new CircuitBreaker($directory);

    check(
        !$second->isOperational(),
        'Suspension persists across instances'
    );

    check(
        $breaker->suspend(),
        'Repeated suspension succeeds'
    );

    check(
        !$breaker->isOperational(),
        'Repeated suspension remains safe'
    );

    check(
        $breaker->resume(),
        'Resume cache'
    );

    check(
        $breaker->isOperational(),
        'Operational state restored'
    );

    check(
        $second->isOperational(),
        'Recovery visible across instances'
    );

    check(
        $breaker->resume(),
        'Repeated recovery succeeds'
    );

    $invalidStates = [
        'empty' => '',
        'unknown' => 'invalid',
        'uppercase' => 'CLOSED',
        'trailing newline' => "closed\n",
        'trailing whitespace' => 'closed ',
        'leading whitespace' => ' closed',
        'partial state' => 'close',
        'oversized state' => str_repeat('x', 1024),
        'valid prefix with invalid suffix' => 'closed-invalid',
    ];

    foreach ($invalidStates as $name => $state) {
        file_put_contents($statePath, $state);

        check(
            !$breaker->isOperational(),
            'Reject ' . $name
        );
    }

    check(
        $breaker->resume(),
        'Recover corrupted state'
    );

    check(
        $breaker->isOperational(),
        'Recovered state is operational'
    );

    unlink($statePath);

    check(
        !$breaker->isOperational(),
        'Deleted state suspends cache'
    );

    check(
        $breaker->suspend(),
        'Recreate missing state safely'
    );

    check(
        !$breaker->isOperational(),
        'Recreated state remains suspended'
    );

    $unavailable = new CircuitBreaker(
        $directory . '/missing'
    );

    check(
        !$unavailable->isAvailable(),
        'Detect unavailable control storage'
    );

    check(
        !$unavailable->isOperational(),
        'Unavailable storage rejects cache usage'
    );

    check(
        !$unavailable->suspend(),
        'Reject suspension without storage'
    );

    check(
        !$unavailable->resume(),
        'Reject recovery without storage'
    );

    unlink($statePath);
    mkdir($statePath, 0700);

    check(
        !$breaker->isOperational(),
        'Reject directory instead of state file'
    );

    check(
        !$breaker->resume(),
        'Reject failed atomic replacement'
    );

    check(
        !$breaker->suspend(),
        'Reject failed suspension write'
    );

    check(
        glob($directory . '/state-*') === [],
        'Temporary files removed after failed writes'
    );

    rmdir($statePath);

    check(
        $breaker->resume(),
        'Recover after filesystem obstruction'
    );

    check(
        $breaker->isOperational(),
        'Final operational state'
    );

    $lockPath = $directory . '/state.lock';

    $firstLock = $breaker->acquireLock();

    check(
        is_resource($firstLock),
        'Acquire exclusive control lock'
    );

    check(
        is_file($lockPath),
        'Stable lock file created'
    );

    check(
        (fileperms($lockPath) & 0777) === 0600,
        'Lock file permissions'
    );

    $secondLock = $second->acquireLock();

    check(
        $secondLock === null,
        'Reject concurrent lock acquisition'
    );

    $second->releaseLock($secondLock);

    check(
        $second->acquireLock() === null,
        'Original lock remains exclusive'
    );

    $breaker->releaseLock($firstLock);

    check(
        is_file($lockPath),
        'Lock file persists after release'
    );

    $secondLock = $second->acquireLock();

    check(
        is_resource($secondLock),
        'Acquire lock after release'
    );

    check(
        $breaker->acquireLock() === null,
        'Second instance holds exclusive lock'
    );

    $second->releaseLock($secondLock);

    $thirdLock = $breaker->acquireLock();

    check(
        is_resource($thirdLock),
        'Repeated lock acquisition succeeds'
    );

    $breaker->releaseLock($thirdLock);

    check(
        $unavailable->acquireLock() === null,
        'Reject lock without control storage'
    );

    check(
        $breaker->isOperational(),
        'Lock lifecycle preserves operational state'
    );
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) {
        if (is_dir($file)) {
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