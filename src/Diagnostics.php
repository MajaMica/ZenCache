<?php

declare(strict_types=1);

namespace ZenCache;

final class Diagnostics
{
    private const METRICS = [
        'bootstrap',
        'request',
        'lock',
        'storage',
        'validation',
        'total',
    ];

    private array $started = [];

    private array $durations = [];

    public function __construct(
        private readonly bool $enabled
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function start(string $metric): void
    {
        if (
            !$this->enabled ||
            !in_array($metric, self::METRICS, true) ||
            isset($this->started[$metric])
        ) {
            return;
        }

        $this->started[$metric] = hrtime(true);
    }

    public function stop(string $metric): void
    {
        if (
            !$this->enabled ||
            !isset($this->started[$metric])
        ) {
            return;
        }

        $elapsed = hrtime(true) - $this->started[$metric];

        unset($this->started[$metric]);

        $this->durations[$metric] =
            ($this->durations[$metric] ?? 0) + $elapsed;
    }

    public function measurements(): array
    {
        $measurements = [];

        foreach (self::METRICS as $metric) {
            if (isset($this->durations[$metric])) {
                $measurements[$metric] =
                    $this->durations[$metric] / 1_000_000;
            }
        }

        return $measurements;
    }

    public function serverTiming(): string
    {
        $metrics = [];

        foreach ($this->measurements() as $name => $duration) {
            $metrics[] = sprintf(
                'zen_%s;dur=%s',
                $name,
                number_format($duration, 3, '.', '')
            );
        }

        return implode(', ', $metrics);
    }
}
