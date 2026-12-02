<?php

declare(strict_types=1);

use ZenCache\Storage;
use ZenCache\StoragePolicy;
use ZenCache\Cleanup;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
$engine = $root . '/src';

try {
    require_once $engine . '/Storage.php';
    require_once $engine . '/StoragePolicy.php';
    require_once $engine . '/Cleanup.php';

    $config = require $root . '/config/default.php';

    if (!StoragePolicy::validate(
        $config,
        $config['public_roots'] ?? []
    )) {
        throw new RuntimeException(
            'Invalid storage configuration'
        );
    }

    $storage = new Storage(
        $config['storage'],
        $config['ttl'],
        $config['max_record_size']
    );

    if (!$storage->isAvailable()) {
        throw new RuntimeException('Storage unavailable');
    }

    $cleanup = new Cleanup(
        $config['storage'],
        $config['ttl'],
        $storage
    );

    $result = $cleanup->run();

    echo "ZenCache Storage Cleanup\n\n";

    foreach ($result as $name => $value) {
        echo str_pad($name, 16) . ": {$value}\n";
    }

    exit($result['failed'] === 0 ? 0 : 1);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);

    exit(1);
}
