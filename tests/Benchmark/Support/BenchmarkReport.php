<?php

namespace Tetranyble\Approval\Tests\Benchmark\Support;

use InvalidArgumentException;
use RuntimeException;

/** Development-only measurements; no timers or query logging in production. */
final class BenchmarkReport
{
    private array $cases = [];

    public function __construct(private array $environment) {}

    public static function integer(string $name, int $default, int $min, int $max): int
    {
        $raw = getenv($name);
        if ($raw === false) {
            return $default;
        }
        $value = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($value === false) {
            throw new InvalidArgumentException($name.' must be an integer between '.$min.' and '.$max);
        }

        return $value;
    }

    /**
     * Run fixture preparation and verification outside the timed region.
     * The operation returns its result; verification returns the number of work units completed.
     * Query counters are optional and must return cumulative count and milliseconds.
     */
    public static function sample(callable $prepare, callable $operation, callable $verify, ?callable $queries = null): array
    {
        $input = $prepare();
        $before = $queries === null ? [0, 0.0] : $queries();
        memory_reset_peak_usage();
        $memory = memory_get_usage();
        $start = hrtime(true);
        $result = $operation($input);
        $elapsed = (hrtime(true) - $start) / 1e6;
        $extra = max(0, memory_get_peak_usage() - $memory);
        $after = $queries === null ? [0, 0.0] : $queries();
        $units = $verify($result, $input);
        if (! is_int($units) || $units < 1) {
            throw new RuntimeException('A benchmark sample must complete positive work');
        }

        return ['elapsed_ms' => $elapsed, 'units' => $units, 'peak_extra_bytes' => $extra,
            'queries' => $queries === null ? null : $after[0] - $before[0],
            'query_ms' => $queries === null ? null : $after[1] - $before[1]];
    }

    public static function percentile(array $sorted, float $p): float
    {
        if ($sorted === [] || $p <= 0 || $p > 1) {
            throw new InvalidArgumentException('Invalid percentile input');
        }

        return (float) $sorted[(int) ceil(count($sorted) * $p) - 1];
    }

    public function add(string $name, array $workload, array $samples, string $unit = 'operations'): void
    {
        if ($samples === []) {
            throw new InvalidArgumentException('Cannot report empty benchmark samples');
        }
        $latencies = array_column($samples, 'elapsed_ms');
        sort($latencies, SORT_NUMERIC);
        $elapsed = array_sum($latencies);
        $units = array_sum(array_column($samples, 'units'));
        $counted = $samples[0]['queries'] !== null;
        $this->cases[] = [
            'name' => $name, 'workload' => $workload, 'sample_count' => count($samples),
            'unit' => $unit, 'units_completed' => $units, 'total_elapsed_ms' => $elapsed,
            'batch_latency_ms' => ['min' => $latencies[0], 'mean' => $elapsed / count($samples),
                'p50' => self::percentile($latencies, 0.50), 'p95' => self::percentile($latencies, 0.95),
                'p99' => self::percentile($latencies, 0.99), 'max' => end($latencies)],
            'throughput_units_per_second' => $elapsed > 0 && ! ($workload['overlapping_worker_samples'] ?? false) ? 1000 * $units / $elapsed : null,
            'peak_extra_bytes_max' => max(array_column($samples, 'peak_extra_bytes')),
            'queries_per_unit' => $counted ? array_sum(array_column($samples, 'queries')) / $units : null,
            'db_reported_query_ms_per_unit' => $counted ? array_sum(array_column($samples, 'query_ms')) / $units : null,
            'samples' => $samples,
        ];
    }

    public function write(string $path): void
    {
        $json = json_encode(['schema_version' => 1, 'environment' => $this->environment,
            'cases' => $this->cases], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL;
        if (file_put_contents($path, $json) === false) {
            throw new RuntimeException('Could not write benchmark report');
        }
        printf("%-34s %8s %8s %12s %12s %12s\n", 'Case', 'Size', 'Samples', 'p50 ms', 'p95 ms', 'Units/sec');
        foreach ($this->cases as $case) {
            printf("%-34s %8s %8d %12.3f %12.3f %12s\n", $case['name'], $case['workload']['size'] ?? '-', $case['sample_count'],
                $case['batch_latency_ms']['p50'], $case['batch_latency_ms']['p95'],
                $case['throughput_units_per_second'] === null ? 'n/a' : sprintf('%.1f', $case['throughput_units_per_second']));
        }
        echo 'JSON report: '.$path.PHP_EOL;
    }

    public static function environment(): array
    {
        return ['php' => PHP_VERSION, 'os' => PHP_OS_FAMILY, 'architecture' => php_uname('m'),
            'opcache_cli' => ini_get('opcache.enable_cli'), 'jit' => ini_get('opcache.jit'),
            'memory_limit' => ini_get('memory_limit'), 'xdebug_loaded' => extension_loaded('xdebug'),
            'source_revision' => getenv('BENCHMARK_REVISION') ?: null, 'captured_at_utc' => gmdate(DATE_ATOM)];
    }
}
