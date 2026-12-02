<?php

declare(strict_types=1);

namespace ZenCache;

final class Cleanup
{
    public function __construct(
        private readonly string $directory,
        private readonly int $ttl,
        private readonly Storage $storage
    ) {
    }

    public function run(): array
    {
        $result = [
            'scanned' => 0,
            'deleted' => 0,
            'retained' => 0,
            'locked' => 0,
            'failed' => 0,
            'bytes_freed' => 0,
        ];

        if (!$this->storage->isAvailable()) {
            return $result;
        }

        $files = new \FilesystemIterator(
            $this->directory,
            \FilesystemIterator::SKIP_DOTS
        );

        foreach ($files as $file) {
            if ($file->isLink() || !$file->isFile()) {
                continue;
            }

            if (!preg_match(
                '/\A([a-f0-9]{64})\.json\z/',
                $file->getFilename(),
                $matches
            )) {
                continue;
            }

            $result['scanned']++;

            $key = $matches[1];
            $path = $file->getPathname();

            if (!$this->isExpired($path)) {
                $result['retained']++;

                continue;
            }

            $lock = $this->storage->acquireLock($key);

            if ($lock === null) {
                $result['locked']++;

                continue;
            }

            try {
                if (!$this->isExpired($path)) {
                    $result['retained']++;

                    continue;
                }

                $size = @filesize($path);

                if (@unlink($path)) {
                    $result['deleted']++;
                    $result['bytes_freed'] += (int) $size;
                } else {
                    $result['failed']++;
                }
            } finally {
                $this->storage->releaseLock($lock);
            }
        }

        return $result;
    }

    private function isExpired(string $path): bool
    {
        clearstatcache(true, $path);

        $modified = @filemtime($path);

        return $modified !== false &&
            time() - $modified >= $this->ttl;
    }
}