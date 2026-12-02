# ZenCache Performance Benchmarks

## Original Production Implementation

- Website: https://nemanjachef.com/
- Measurement date: December 2, 2026
- Engine version: 0.1.0
- Measurement tool: curl
- Request type: HTTPS GET
- Language cookie: pll_language=en

## Baseline

Measurements collected before enabling ZenCache.

| Request | TTFB (ms) | Total (ms) |
|---|---:|---:|
| 1 | 1185.822 | 1361.073 |
| 2 | 1295.623 | 1573.662 |
| 3 | 1255.525 | 1539.231 |
| 4 | 1132.539 | 1481.455 |
| 5 | 1187.062 | 1442.082 |
| Mean | 1211.314 | 1479.501 |

## ZenCache Enabled

| Request | Cache Status | TTFB (ms) | Total (ms) |
|---|---|---:|---:|
| 1 | MISS | 1173.487 | 1387.907 |
| 2 | HIT | 326.664 | 554.680 |
| 3 | HIT | 410.399 | 777.752 |
| 4 | HIT | 400.274 | 712.649 |
| 5 | HIT | 413.642 | 752.549 |

All five requests returned HTTP 200.

## Results

| Metric | Baseline | Cache HIT |
|---|---:|---:|
| Mean TTFB | 1211.314 ms | 387.745 ms |
| Mean total request time | 1479.501 ms | 699.408 ms |

- TTFB reduction: approximately 68.0%
- Relative TTFB improvement: approximately 3.12x
- Total request time reduction: approximately 52.7%

## Reproduction

```bash
for i in {1..5}; do
    curl -s -D - -o /dev/null \
        -b 'pll_language=en' \
        -w "TTFB: %{time_starttransfer}s | Total: %{time_total}s\n" \
        https://nemanjachef.com/ |
        grep -Ei 'HTTP/|X-ZenCache|TTFB'
done
```

Cache HIT and MISS responses must be analyzed separately.

## Interpretation

The results demonstrate a measurable reduction in response latency for eligible cached requests.

TTFB includes network and server-side latency and should not be interpreted as isolated PHP execution time.

The measurement sample is limited and does not establish long-term performance guarantees.

ZenCache targets server response latency. It does not directly optimize JavaScript execution, Total Blocking Time or frontend rendering.

In the original production configuration, PageSpeed Insights measurements may bypass the cache when the required language cookie is absent.

## Benchmark Scope

These measurements belong to the original production implementation,
before extraction into the standalone repository.

They are retained as historical engineering evidence.

The standalone storage policy, generalized cookie identity and
deployment packaging have not been benchmarked against production.

No equivalent performance improvement is guaranteed for other
applications, hosting environments or request distributions.
