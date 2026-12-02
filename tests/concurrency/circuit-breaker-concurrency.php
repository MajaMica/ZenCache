<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/CircuitBreaker.php';

use ZenCache\CircuitBreaker;

if ($argc !== 3) {
    exit(1);
}

$directory = $argv[1];
$mode = $argv[2];

$breaker = new CircuitBreaker($directory);

$started = hrtime(true);

$lock = $breaker->acquireLock(
    $mode === 'blocking'
);

$elapsed = (hrtime(true) - $started) / 1e9;

if ($mode === 'hold') {
    if (!is_resource($lock)) {
        echo "FAIL: Cannot acquire primary lock\n";

        exit(1);
    }

    try {
        echo "LOCK_ACQUIRED\n";

        fflush(STDOUT);

        sleep(8);
    } finally {
        $breaker->releaseLock($lock);
    }

    echo "LOCK_RELEASED\n";

    exit(0);
}

if ($mode === 'probe') {
    if ($lock === null) {
        echo "LOCK_BLOCKED\n";

        exit(0);
    }

    $breaker->releaseLock($lock);

    echo "LOCK_ACQUIRED\n";

    exit(0);
}

if ($mode === 'blocking') {
    if (!is_resource($lock)) {
        echo "FAIL: Blocking acquisition failed\n";

        exit(1);
    }

    $breaker->releaseLock($lock);

    printf(
        "WAIT_SECONDS=%.6f\n",
        $elapsed
    );

    echo "LOCK_ACQUIRED\n";

    exit(0);
}

$breaker->releaseLock($lock);

exit(1);