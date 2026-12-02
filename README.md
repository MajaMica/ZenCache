# ZenCache

### Native PHP Full-Page Caching Engine for WordPress

**Engineered for correctness. Designed for performance.**

![PHP](https://img.shields.io/badge/PHP-8.3%20%7C%208.4-777BB4)
![Version](https://img.shields.io/badge/version-0.1.0-blue)
![Unit Tests](https://img.shields.io/badge/unit%20tests-456%20passing-brightgreen)
![Dependencies](https://img.shields.io/badge/external%20PHP%20libraries-none-brightgreen)
[![CI](https://github.com/MajaMica/ZenCache/actions/workflows/ci.yml/badge.svg)](https://github.com/MajaMica/ZenCache/actions/workflows/ci.yml)

## Overview

ZenCache is an independently engineered, file-based full-page caching engine written in native PHP.

It reduces WordPress application bootstrap overhead by serving validated cached responses before the full application lifecycle is initialized.

The engine prioritizes response integrity, concurrency safety, explicit request eligibility and predictable failure handling over maximum cache coverage.

No Redis. No external caching libraries. No third-party caching plugins.

## Engineering Principles

- Correctness before performance.
- Explicit eligibility before cache coverage.
- Atomic persistence before storage efficiency.
- Coordinated invalidation before stale content delivery.
- Conservative fallback before application disruption.
- Minimal infrastructure requirements.

## Architecture

ZenCache separates the caching engine from its WordPress integration, deployment tooling and application configuration.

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

Rejected requests bypass the cache. Ineligible responses and stale generations prevent cache persistence.

### Core Components

| Component | Responsibility |
|---|---|
| Request | Conservative request eligibility and cookie validation |
| Response | HTTP response eligibility and content validation |
| Entry | Cache record serialization and integrity |
| HeaderPolicy | Controlled HTTP header persistence |
| Storage | File-based storage and bounded entry locking |
| StoragePolicy | Private storage location validation |
| Invalidation | Generation-based cache invalidation |
| CircuitBreaker | Persistent cache availability state |
| InvalidationCoordinator | Coordinated lifecycle transitions and recovery |
| Cleanup | Expiration and storage maintenance |
| Diagnostics | Optional internal performance instrumentation |
| Cache | Request-to-response lifecycle orchestration |

## Security Model

ZenCache follows a restrictive eligibility model.

- Explicit host, path and HTTP method allowlists.
- HTTPS-only request eligibility.
- Authentication and conditional request exclusions.
- Strict cookie validation against configured variants.
- Separate cache identities for permitted cookie variants.
- Response validation and controlled header persistence.
- Rejection of responses containing Set-Cookie headers.
- Private cache and control storage validation.
- Atomic cache record persistence.
- Generation verification before cache writes.
- Persistent circuit breaker and emergency revocation.

The default configuration is disabled and requires explicit deployment configuration.

See [Security](docs/SECURITY.md) for the security model and operational constraints.

## Production Validation

The original ZenCache implementation was deployed to a production WordPress application on December 2, 2026.

| Metric | Uncached | ZenCache HIT |
|---|---:|---:|
| Average TTFB | 1,211 ms | 388 ms |
| TTFB reduction | - | 68.0% |
| Relative improvement | - | 3.12x |

The baseline consists of five uncached requests. The cached measurement consists of four confirmed HIT responses.

Measurements used equivalent cookie-bearing HTTPS requests.

These results represent the original production implementation and the measured request sample. They are not performance guarantees or benchmarks of every subsequent standalone engine revision.

See [Benchmarks](docs/BENCHMARKS.md) and [Diagnostics](docs/DIAGNOSTICS.md).

## Engineering Validation

| Validation layer | Local result |
|---|---:|
| Unit tests | 456 passing |
| Unit test suites | 12 passing |
| HTTP lifecycle scenarios | 7 passing |
| HTTP requests | 14 passing |
| Inter-process concurrency checks | 5 passing |
| PHP syntax validation | Passed |
| WordPress package integrity | Passed |

Local validation was performed using PHP 8.3.

GitHub Actions is configured to execute validation on PHP 8.3 and PHP 8.4.

The HTTP integration harness validates cache lifecycle behavior independently of a complete WordPress installation.

## Repository Structure

    ZenCache/
    ├── src/
    ├── config/
    ├── integrations/
    │   └── wordpress/
    ├── scripts/
    ├── tests/
    │   ├── unit/
    │   ├── integration/
    │   └── concurrency/
    ├── docs/
    ├── .github/
    │   └── workflows/
    └── README.md

## Development

Requirements:

- PHP 8.3 (locally validated)
- PHP 8.4 (CI validation pending)
- Linux-compatible filesystem
- Bash
- cURL
- Standard Unix command-line utilities

No Composer installation or external PHP test framework is required.

### Run unit tests and package validation

    bash scripts/test.sh

### Run HTTP lifecycle tests

    bash scripts/test-http.sh

### Run concurrency tests

    bash scripts/test-concurrency.sh

### Build the WordPress package

    bash scripts/build-wordpress.sh

The generated deployment package is available under:

    dist/wordpress/

Generated artifacts are excluded from version control.

## Deployment Model

ZenCache integrates with WordPress through:

- An advanced-cache drop-in.
- A dedicated engine bootstrap.
- A must-use plugin for invalidation.
- Explicit application configuration.
- Private cache and control directories.
- A standalone maintenance CLI.

The current implementation targets single-instance deployments using a local filesystem.

It is not a distributed cache, reverse proxy or CDN.

See [Deployment](docs/DEPLOYMENT.md) before enabling the engine.

## Current Status

Version 0.1.0 is an early development version.

The original engine has been validated in production. The standalone repository introduces generalized configuration, cookie identities, storage location validation and reproducible deployment packaging.

Additional runtime validation of the new WordPress storage integrations and end-to-end cookie variant isolation remains pending.

Storage validation failures during invalidation require operational attention because existing cache entries may remain stale.

Production deployment requires application-specific eligibility review and operational validation.

## Documentation

- [Architecture](docs/ARCHITECTURE.md)
- [Security](docs/SECURITY.md)
- [Testing](docs/TESTING.md)
- [Benchmarks](docs/BENCHMARKS.md)
- [Diagnostics](docs/DIAGNOSTICS.md)
- [Deployment](docs/DEPLOYMENT.md)

## Author

**Marija Dogandzic — ZenCode**

Independent software engineering.

[Portfolio](https://zencodelab.dev/) · [GitHub](https://github.com/MajaMica)

---

Performance is a measurable outcome.

Correctness is an architectural requirement.
