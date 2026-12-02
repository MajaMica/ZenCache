# ZenCache

[![CI](https://github.com/MajaMica/ZenCache/actions/workflows/ci.yml/badge.svg)](https://github.com/MajaMica/ZenCache/actions/workflows/ci.yml)

A file-based full-page cache for WordPress, written in PHP with no external PHP dependencies.

ZenCache runs as an `advanced-cache.php` drop-in and serves cached HTML before the full WordPress application is initialized. Requests are cached only when they match configured host, path, method and cookie policies.

The engine targets single-server deployments using a local filesystem.

## Why I built it

I needed full-page caching for a custom WordPress application I developed for a client. Rather than installing another third-party plugin, I wanted to build a caching layer I could understand, control and maintain myself.

The initial implementation had to account for language cookies, content invalidation and concurrent requests. I also wanted to prevent responses generated under an outdated cache generation from being written after invalidation.

I kept the infrastructure simple: PHP, a local filesystem and no external caching service.

ZenCache grew from that implementation into a standalone project.

## Project Status

Version 0.1.0 is an early development version.

The original implementation was deployed to production on December 2, 2026.

The standalone version introduces generalized configuration, cookie identities, storage location validation and a WordPress deployment builder.

Automated validation has passed on PHP 8.3 and PHP 8.4 through GitHub Actions.

The standalone revision has not yet been deployed to production. The following areas require further validation:

- WordPress bootstrap and storage policy integration.
- WordPress CLI invalidation.
- End-to-end cookie variant isolation.
- Emergency revocation under storage failure.
- Production maintenance configuration.

If storage validation prevents invalidation or emergency revocation, existing cache entries may remain stale. Operators must disable caching and resolve the underlying failure.

Caching is disabled in the default configuration.

## Quick Start

Clone the repository:

    git clone https://github.com/MajaMica/ZenCache.git
    cd ZenCache

Build the WordPress package:

    bash scripts/build-wordpress.sh

The generated package is available in `dist/wordpress/`.

It contains the engine, configuration, advanced-cache drop-in, must-use invalidation plugin and maintenance utility.

Before installation, follow the [deployment guide](docs/DEPLOYMENT.md) to configure private storage directories, initialize runtime state and review request eligibility.

The build script does not install or activate the cache.

### Verify Cache Behavior

The `X-ZenCache` response header identifies the cache status:

| Status | Meaning |
|---|---|
| HIT | A validated cached response was served |
| MISS | An eligible request entered the application rendering lifecycle |
| BYPASS | The cache was skipped |

For an eligible anonymous request:

    curl -s -D - -o /dev/null https://example.com/

Repeat the request and inspect the response headers.

A MISS does not guarantee that the generated response was stored. Response validation may reject it.

### Maintenance

The generated package includes:

    dist/wordpress/scripts/cleanup.php

The maintenance utility removes expired cache records. It is not a replacement for generation-based invalidation.

Use the configuration belonging to the target deployment when running maintenance.

## Request Lifecycle

    Incoming HTTPS Request
              |
              v
    Storage and Request Validation
              |
              v
       Circuit Breaker
              |
              v
    Generation and Cache Lookup
              |
        +-----+-----+
        |           |
       HIT         MISS
        |           |
        v           v
     Cached       Entry Lock
     Response        |
                     v
              Application Rendering
                     |
                     v
              Response Validation
                     |
                     v
              Generation Verification
                     |
                     v
                Atomic Storage

Requests that fail validation bypass the cache. Lock contention may also cause a request to continue through WordPress without caching.

Responses that fail validation or belong to an outdated generation are not persisted.

### Generation-Based Invalidation

Cache identities include the active generation.

When content changes, the invalidation coordinator suspends cache operation, advances the generation and resumes operation after successful completion.

Records from previous generations no longer match the active cache identity.

Before storing a newly rendered response, the engine verifies that the generation has not changed during rendering. This prevents an outdated render from being written after successful invalidation.

Invalidation does not provide transactional consistency with the WordPress database. Requests already in progress may complete using an earlier application state.

### Storage and Locking

Cache records are written to temporary files and persisted through atomic replacement.

The storage layer uses 64 lock slots rather than creating an unlimited number of individual entry lock files.

This bounds the number of lock files at the cost of possible contention between unrelated cache entries.

The cache and control directories must be separate, accessible and outside configured public directories.

## Core Components

| Component | Responsibility |
|---|---|
| Request | Request eligibility and cookie validation |
| Response | HTTP response and content validation |
| Entry | Cache record serialization and integrity |
| HeaderPolicy | Response header filtering |
| Storage | Filesystem storage and striped locking |
| StoragePolicy | Storage location validation |
| Invalidation | Generation management and revocation |
| CircuitBreaker | Persistent operational state |
| InvalidationCoordinator | Generation rotation and recovery |
| Cleanup | Expired record maintenance |
| Diagnostics | Internal execution timing |
| Cache | Request-to-response lifecycle |

## Cache Eligibility

A request must satisfy the configured host, path and method allowlists and use HTTPS.

Requests containing unsupported query strings, authorization values, range headers, conditional headers or cookies are excluded.

The default cookie policy accepts only requests without cookies.

An optional policy supports one explicitly configured cookie name with one or more permitted values. Each permitted variant receives a distinct cache identity.

Allowed cookie values must represent public content variants, not authentication or personalized sessions.

### Response Validation

Only eligible HTTP 200 HTML responses are stored.

The engine rejects responses containing Set-Cookie headers, unsupported variation headers, incompatible cache directives or incomplete HTML.

Only approved response headers are persisted.

### Failure Handling

A persistent circuit breaker coordinates cache availability.

Invalidation failures trigger recovery procedures, including generation revocation where possible.

Storage validation failures and filesystem errors may require manual intervention.

See [Security](docs/SECURITY.md) for the security model and operational constraints.

## Limitations

- Single-server deployment with local filesystem storage.
- Linux-compatible filesystem and locking semantics required.
- HTTPS requests only.
- Restricted request and cookie coverage.
- WordPress-specific response lifecycle integration.
- No distributed cache coordination.
- No transactional consistency with the application database.
- No independent security audit.

ZenCache is not a reverse proxy, CDN or frontend optimization tool.

## Production Measurements

The following measurements were collected from the original implementation on December 2, 2026.

The test used cURL over HTTPS against the production website, with equivalent GET requests carrying the same language cookie.

| TTFB | Uncached | Cache HIT |
|---|---:|---:|
| Requests | 5 | 4 |
| Minimum | 1,133 ms | 327 ms |
| Median | 1,187 ms | 405 ms |
| Mean | 1,211 ms | 388 ms |
| Maximum | 1,296 ms | 414 ms |

Mean TTFB decreased by approximately 68% in this sample.

These measurements include network and server-side latency. They do not represent isolated PHP execution time.

The sample is small and does not establish sustained throughput or performance under concurrent production traffic.

### Local Diagnostics

Separate measurements of the original implementation were collected in DDEV using PHP 8.3.

| Metric | Result |
|---|---:|
| Cache HIT requests | 5 |
| Mean internal cache execution | 0.932 ms |
| Mean cache HIT TTFB | 33.09 ms |
| Single cache MISS TTFB | 202.62 ms |

Internal execution durations were collected through the optional diagnostics module and exposed through the `Server-Timing` response header.

These measurements cover the original implementation, not the subsequent standalone revision.

See [Benchmarks](docs/BENCHMARKS.md) for individual request measurements and reproduction commands, and [Diagnostics](docs/DIAGNOSTICS.md) for internal timing details.

## Testing

| Validation | Local result |
|---|---:|
| Unit assertions | 456 passing |
| Unit test suites | 12 passing |
| HTTP lifecycle scenarios | 7 passing |
| HTTP requests | 14 passing |
| Inter-process concurrency checks | 5 passing |
| PHP syntax validation | Passed |
| WordPress package integrity | Passed |

Local tests were performed using PHP 8.3.

GitHub Actions runs the validation suite on PHP 8.3 and PHP 8.4.

The HTTP tests use an isolated PHP server with simulated application lifecycle state. They do not require a complete WordPress installation.

The concurrency tests verify inter-process locking behavior rather than sustained parallel HTTP load.

## Development

Requirements:

- PHP 8.3 or 8.4
- Linux-compatible filesystem
- Bash
- cURL
- Standard Unix command-line utilities

No Composer installation or external PHP testing framework is required.

Run the validation suite:

    bash scripts/test.sh
    bash scripts/test-http.sh
    bash scripts/test-concurrency.sh

Build the deployment package:

    bash scripts/build-wordpress.sh

Generated deployment artifacts are excluded from version control.

## Repository Structure

    src/                     Core cache components
    config/                  Default configuration
    integrations/wordpress/  WordPress runtime integration
    scripts/                 Build, test and maintenance utilities
    tests/unit/              Component regression tests
    tests/integration/       HTTP lifecycle tests
    tests/concurrency/       Inter-process locking tests
    docs/                    Technical documentation
    .github/workflows/       Continuous integration

## Documentation

- [Architecture](docs/ARCHITECTURE.md)
- [Security](docs/SECURITY.md)
- [Testing](docs/TESTING.md)
- [Benchmarks](docs/BENCHMARKS.md)
- [Diagnostics](docs/DIAGNOSTICS.md)
- [Deployment](docs/DEPLOYMENT.md)

## License

Copyright (C) 2026 Marija Dogandzic.

ZenCache is licensed under the GNU General Public License,
version 2 or, at your option, any later version (GPL-2.0-or-later).

See [LICENSE](LICENSE) for the full license text.

## Author

Marija Dogandzic — ZenCode

[Portfolio](https://zencodelab.dev/) · [GitHub](https://github.com/MajaMica)
