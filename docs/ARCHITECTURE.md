# ZenCache Architecture

## Architectural Model

ZenCache operates as an early application-layer cache.

Eligible cache HIT requests are served before the full WordPress application lifecycle is initialized.

Cache MISS requests continue through the original application. The generated response is evaluated before being persisted.

## Request Lifecycle

```mermaid
flowchart TD
    A[Incoming HTTPS Request] --> B[WordPress Advanced Cache]
    B --> C[Storage and Request Validation]
    C -->|Rejected| D[WordPress BYPASS]
    C -->|Eligible| E[Circuit Breaker]
    E -->|Unavailable| D
    E -->|Operational| F[Generation and Cache Lookup]
    F -->|Valid Entry| G[Cache HIT]
    F -->|Missing Entry| H[Entry Lock]
    H -->|Unavailable| D
    H -->|Acquired| I[WordPress Rendering]
    I --> J[Response Validation]
    J -->|Rejected| K[Original Response]
    J -->|Accepted| L[Generation Verification]
    L -->|Changed| K
    L -->|Unchanged| M[Atomic Storage]
    M --> K
```

## Component Responsibilities

| Component | Responsibility |
|---|---|
| advanced-cache.php | WordPress integration and initialization fallback |
| bootstrap.php | Dependency loading and engine construction |
| config.php | Runtime configuration and eligibility scope |
| Request.php | Incoming request validation |
| Cache.php | Cache lifecycle orchestration |
| Response.php | Response eligibility validation |
| HeaderPolicy.php | Response header filtering |
| Entry.php | Cache record serialization and decoding |
| Storage.php | Atomic persistence, retrieval and striped locking |
| Invalidation.php | Generation management and revocation |
| CircuitBreaker.php | Persistent operational state and coordination locks |
| InvalidationCoordinator.php | Coordinated generation rotation and recovery |
| Cleanup.php | Expired record maintenance |
| StoragePolicy.php | Storage location validation |
| Diagnostics.php | Internal performance instrumentation |

## Storage Architecture

Cache records are stored outside the public document root.

The storage layer uses hashed cache identities, temporary files and atomic replacement.

A bounded set of 64 lock slots prevents unbounded creation of per-entry lock files.

Lock contention may cause requests to bypass the cache rather than wait for another request to finish rendering.

## Cache Identity

The cache identity includes the engine version, active generation, HTTPS scheme, configured host, request path and hashed cookie identity.

Generation changes make previous cache records unreachable through the active identity.

## Invalidation

Invalidation is coordinated through a persistent control lock.

The coordinator suspends cache operation, rotates the generation and resumes operation after successful completion.

Failed invalidation attempts trigger conservative recovery procedures, including generation revocation where possible.

## Application Integration

The WordPress application adapter connects selected content and configuration lifecycle events to cache invalidation.

ZenCache does not modify the frontend rendering architecture, animation engine, JavaScript bundles or visual presentation.

## Architectural Boundaries

ZenCache is not a distributed cache, reverse proxy or CDN.

Its current implementation targets a single application instance using local filesystem storage.

Filesystem failure, unsupported response lifecycles and application-specific personalization require additional consideration before expanding cache coverage.

## Standalone Repository

The source engine is located in src/, with configuration in config/
and WordPress integration files in integrations/wordpress/.

The deployment builder generates the runtime directory structure
under dist/wordpress/.

StoragePolicy validates configured cache and control directories
against explicit public roots and available application roots.

The directories must be separate, accessible and outside all
configured public roots.

Cookie identities distinguish anonymous requests from explicitly
configured cookie variants.

The engine retains WordPress-specific response lifecycle integration.
