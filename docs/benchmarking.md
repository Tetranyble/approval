# Performance benchmarks

The benchmark suite measures the actual package implementation. It is maintainer tooling, not part of the production runtime, and is excluded from Composer distributions by the existing `/tests export-ignore` rule. No benchmark-specific database migrations, production dependencies, service bindings or `.env` keys are required. The `BENCHMARK_*` values below are process-level controls for development scripts, not package configuration settings.

Install the development dependencies in a checkout of the package. Apply the consolidated migrations, concurrency harness and workspace security changes before benchmarking this revision. Use the same PHP/framework/dependency versions and database configuration when comparing commits. Disable Xdebug and coverage. Record hardware, server location, PHP settings, database version, isolation level and the commit under test. Avoid running benchmarks on an overloaded host.

## Domain measurements

```sh
BENCHMARK_REVISION=$(git rev-parse HEAD) \
BENCHMARK_SAMPLES=100 BENCHMARK_ITERATIONS=10 \
BENCHMARK_OUTPUT=benchmark-domain.json \
composer benchmark:domain
```

Alternatively run `php tests/Benchmark/domain.php` directly. This suite loads the real package classes through Composer but does not boot Laravel or use a database. It uses deterministic inputs and checks that each measured batch returns its expected result. Three warm-up batches per case are excluded. The scenario matrix is:

| Workload | Sizes | Timed region |
| --- | --- | --- |
| Workflow compilation | 10, 100, 500 stages | Definition validation, canonical hash and compilation of a dependency chain |
| Workflow routing | 10, 100, 500 stages | Plan activation of the final waiting stage in an already compiled chain |
| Count threshold | 10, 100, 1,000, 10,000 voters | Evaluate a half-approved committee needing one more approval |
| Weighted threshold | Same voter sizes | Weighted approval and pending-weight evaluation |
| Role assignment | 10, 100, 1,000, 10,000 eligible people | Resolve eligible users against a prebuilt directory |
| Delegation evidence | 10, 100, 1,000, 10,000 grants | Validate and scan evidence with one applicable grant at the end |

Fixture construction (except workflow-definition parsing) is excluded. These are focused microbenchmarks, not full application throughput measurements. The committee cases do not measure creation of the `DecisionContext` or all nine categories together.

## Database measurements

The database suite uses real Testbench application services and Eloquent adapters with committed transactions. It requires the same PHP extensions as the integration suite and the appropriate PDO driver. The existing test environment guards require an explicit external database opt-in and an `_test` or `_testing` database name. The benchmark additionally refuses a non-empty schema (an empty Laravel migration ledger is permitted). It uses ordinary `migrate` and `migrate:reset`, not `migrate:fresh`. Never point it at a database containing important data. Use a dedicated database and user, and do not run other tests or workers against that database concurrently. If migration setup fails, inspect the disposable database before retrying.

Example using PostgreSQL:

```sh
export APPROVAL_TEST_ALLOW_EXTERNAL_DB=true
export APPROVAL_TEST_DB_CONNECTION=pgsql
export APPROVAL_TEST_DB_DATABASE=approval_benchmark_test
export APPROVAL_TEST_DB_HOST=127.0.0.1
export APPROVAL_TEST_DB_PORT=5432
export APPROVAL_TEST_DB_USERNAME=approval
export APPROVAL_TEST_DB_PASSWORD='your-test-only-password'

BENCHMARK_DATABASE=1 BENCHMARK_INBOX_ROWS=1000 \
BENCHMARK_SAMPLES=30 BENCHMARK_CONCURRENT_ROUNDS=10 \
BENCHMARK_OUTPUT=benchmark-pgsql.json composer benchmark:database
```

For MySQL use `APPROVAL_TEST_DB_CONNECTION=mysql`, port 3306 and a separate disposable database. Keep the database's actual isolation level and identifier collation; they matter to both correctness and timing. For a SQLite smoke run use `APPROVAL_TEST_DB_CONNECTION=sqlite` and `APPROVAL_TEST_DB_DATABASE=:memory:`. SQLite omits the process race and cannot establish server-database concurrency performance. The benchmark runs only by explicit path and opt-in; it is not included in `composer test` or `composer quality`.

The setup publishes a one-stage workflow with two parallel approvers and an `ALL` rule, then seeds the configured number of pending requests through actual submission commands (not bulk SQL or fake approval rows). Fixture setup and correctness checks are outside the timed region. The single-operation cases exclude one warm-up; draining worker batches and process races are measured from the first batch. Cases include:

- Submission, first vote and final authorizing vote (the database grows during these cases; initial size and inbox measurement row count are recorded).
- Guarded inbox first and next cursor page (50 records), and request details.
- Two simultaneous voters against the same request, using the existing independent-process race harness. Report separate full process-wall latency and child command latency. Check that both votes commit and only one authorization event exists. This is a repeated two-worker contention experiment, **not** sustained many-client load. Child durations overlap, so their throughput is intentionally omitted; use the wall-clock throughput. The reported PHP peak for the wall-clock case does not include child memory.
- General outbox drain and business execution projection, claiming and completion using the actual workers and repositories. The test publisher and business handler only count accepted calls in memory; no email, SMS, broker, network or external business operations are performed. These measurements isolate package overhead and must not be used as external delivery capacity estimates.

Host authorization and runtime facts are deterministic test implementations, not measurements of an actual host permission system or directory service. For production end-to-end latency, run separate load tests in a representative host application with actual security, network and transport dependencies.

### Development controls

| Variable | Default | Purpose |
| --- | --- | --- |
| `BENCHMARK_SAMPLES` | 50 (domain), 30 (database) | Measured samples per fixed-size case; 5–1,000 |
| `BENCHMARK_ITERATIONS` | 10 | Domain operations per batch; 1–1,000 |
| `BENCHMARK_DATABASE` | unset | Set to `1` to explicitly enable the database suite |
| `BENCHMARK_INBOX_ROWS` | 1,000 | Initial pending requests; 100–100,000 (seeding may be expensive) |
| `BENCHMARK_BATCH_SIZE` | 100 | Outbox/business batch limit; 1–1,000 |
| `BENCHMARK_CONCURRENT_ROUNDS` | 5 | Two-worker experiments on MySQL/PostgreSQL; 0–100 |
| `BENCHMARK_OUTPUT` | `benchmark-domain.json` or `benchmark-database.json` | Report destination |
| `BENCHMARK_REVISION` | unset | Optional commit identifier recorded in the report |

Run at increasing inbox sizes (e.g. 100, 1,000 and 10,000) in independent empty databases. Large seed counts can take time and disk space. Begin with 100 pending requests and five samples to check the environment. If any correctness assertion fails, fix the defect before reporting results; do not silently omit failed operations.

## Reading the report

Each JSON report contains environment information, workload dimensions, individual samples, sample count, completed units, summed timed duration, nearest-rank p50/p95/p99/min/max batch latency, units per second, and maximum extra allocated PHP memory. Query counts and summed Laravel `QueryExecuted` milliseconds per unit are available for database cases. The instrumentation counts queries without retaining SQL or parameters. SQL timings include query execution, driver/network overhead and possibly lock waits, but are **not direct lock-wait measurements**. Inspect server-specific lock and query-plan statistics in a separate diagnostic run.

Domain latency describes a batch of `BENCHMARK_ITERATIONS` operations; divide by the fixed iteration count for average time within a batch, not an individual-operation tail percentile. Database single-command samples time individual operations. Worker drain samples time batches whose actual sizes may vary, especially the final batch; compare throughput and batch sizes as well as latency. Percentiles with few samples, especially p99, are noisy. Prefer at least 100 samples for tail comparisons and repeat independent runs. Throughput excludes setup, correctness checks and warm-up; it is not an SLA or capacity guarantee. Extra PHP allocated memory excludes fixture memory, PHP process RSS, database memory and external services.

Compare like-for-like workloads and environment settings across revisions. Investigate material differences using profiles and query plans before optimizing. Do not set an arbitrary CI timing threshold on a shared runner; measure stable repeatable baselines first. The manually dispatched `Benchmarks` GitHub workflow generates JSON artifacts without adding noisy time limits to the normal release gates. Functional failures still fail that workflow.
