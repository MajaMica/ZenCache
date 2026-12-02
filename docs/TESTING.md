# ZenCache Testing

## Validation Strategy

ZenCache uses native PHP component tests, isolated HTTP integration
tests, inter-process concurrency checks and deployment package
validation.

No external PHP testing framework is required.

## Component Test Results

| Component | Passing Assertions |
|---|---:|
| Storage | 28 |
| StoragePolicy | 33 |
| Invalidation | 18 |
| Request | 80 |
| Response | 45 |
| Entry | 33 |
| HeaderPolicy | 48 |
| Cleanup | 19 |
| CircuitBreaker | 51 |
| InvalidationCoordinator | 50 |
| Revocation | 26 |
| Diagnostics | 25 |
| Total | 456 |

All 12 unit test suites passed locally using PHP 8.3.

## Running Tests

From the repository root:

    bash scripts/test.sh

The runner performs PHP syntax validation, unit regression testing
and WordPress deployment package validation.

## HTTP Lifecycle Validation

    bash scripts/test-http.sh

| Scenario | First Request | Second Request |
|---|---|---|
| Normal response | MISS | HIT |
| Stale generation | MISS | MISS |
| Early termination | MISS | MISS |
| Interrupted flush | MISS | MISS |
| Buffer cleaning | MISS | MISS |
| Set-Cookie response | MISS | MISS |
| Incomplete HTML | MISS | MISS |

All seven scenarios and fourteen HTTP requests passed locally.

The runner verifies HTTP status, cache status, response content
and preservation of the expected Set-Cookie header.

The harness uses an isolated PHP server, temporary storage and
simulated application lifecycle state.

It does not require a complete WordPress installation.

## Concurrency Validation

    bash scripts/test-concurrency.sh

The inter-process test verifies:

- Exclusive lock acquisition.
- Non-blocking contention rejection.
- Blocking lock acquisition.
- Original lock release.
- Lock availability after release.

All five checks passed locally.

The observed blocking wait was approximately 7.867 seconds.

These checks do not constitute exhaustive parallel HTTP load testing.

## Deployment Package Validation

    bash scripts/build-wordpress.sh

The builder validates PHP syntax and verifies that packaged core
files match their source counterparts.

Generated deployment artifacts are excluded from version control.

## Continuous Integration

GitHub Actions is configured to execute:

- Unit tests and package validation.
- HTTP lifecycle tests.
- Concurrency validation.

The configured PHP matrix is 8.3 and 8.4.

Remote CI execution remains pending until the initial push.

## Production Compatibility Regression

Request tests preserve regression coverage for empty authorization
headers, non-empty authorization values, conditional requests,
unsupported cookies and malformed raw cookie representations.

Additional tests cover anonymous requests, configurable cookie
variants and distinct cookie identities.

## Validation Boundaries

The original engine demonstrated successful production cache HIT
behavior and measurable TTFB improvement.

The standalone revision requires additional validation of:

- WordPress bootstrap storage policy integration.
- WordPress CLI invalidation.
- Emergency revocation under storage failure.
- End-to-end cookie variant isolation.
- Production maintenance configuration.
- PHP 8.4 compatibility through CI.

Unit tests and isolated integration tests do not replace application
specific deployment verification or independent security auditing.
