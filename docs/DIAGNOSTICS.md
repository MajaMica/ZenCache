# ZenCache Performance Diagnostics

## Overview

ZenCache includes an optional native performance
diagnostics module with no external dependencies.

The module uses PHP's monotonic high-resolution clock
to measure internal cache execution phases.

Diagnostics are disabled by default and can be enabled
independently of the cache engine.

## Configuration

    'diagnostics' => false,

## Architecture

The Diagnostics class is injected into the Cache
through constructor dependency injection.

Measurements are accumulated across repeated operations
and exposed through the HTTP Server-Timing header.

## Metrics

| Metric | Description |
|---|---|
| zen_bootstrap | Dependency loading and object initialization |
| zen_request | Request eligibility validation |
| zen_lock | Lock acquisition |
| zen_storage | Cache record reading |
| zen_validation | Entry decoding and response validation |
| zen_total | Total instrumented execution time |

All durations are expressed in milliseconds.

## Historical Local Benchmark

Environment: DDEV, PHP 8.3.

Five consecutive cache HIT requests:

| Metric | Average |
|---|---:|
| Bootstrap | 0.0156 ms |
| Request | 0.0084 ms |
| Lock | 0.0474 ms |
| Storage | 0.1070 ms |
| Validation | 0.6386 ms |
| Total | 0.9316 ms |

Average cache HIT TTFB: 33.09 ms.

Single cache MISS TTFB: 202.62 ms.

Observed TTFB reduction: 83.67%.

These results represent a limited local benchmark,
not a production load test.

## Original Implementation Verification

- 403 component assertions passed, including 25 diagnostics assertions.
- Isolated HTTP lifecycle validation was performed.
- 7 cookie eligibility scenarios passed.
- Cache HIT and MISS HTML responses were identical.
- Independent configuration toggles verified.
- Existing response and invalidation protections passed regression tests.

## Security

Diagnostics expose execution durations only.

No request contents, cookie values, cache keys,
filesystem paths or cached HTML are exposed.

Server-Timing metrics are emitted only on cache HIT
responses when diagnostics are enabled.

## Limitations

Internal execution time does not represent full TTFB.

Network latency, web server processing, PHP startup,
configuration loading and other infrastructure delays
may occur outside the instrumented execution window.

MISS and BYPASS execution times are not exposed
through Server-Timing in this implementation.

These historical measurements do not establish the performance of subsequent standalone revisions.

## Standalone Revision

The current unit regression suite includes 25 diagnostics assertions.

The additional storage validation and generalized cookie policy have
not been independently benchmarked in production.

The bootstrap timing includes storage policy validation when executed
through the standalone WordPress bootstrap.
