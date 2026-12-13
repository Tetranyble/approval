<?php

namespace Tetranyble\Approval\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Tests\Benchmark\Support\BenchmarkReport;

final class BenchmarkReportTest extends TestCase
{
    public function test_nearest_rank_percentiles(): void
    {
        self::assertSame(3.0, BenchmarkReport::percentile([1, 2, 3, 4, 5], 0.5));
        self::assertSame(5.0, BenchmarkReport::percentile([1, 2, 3, 4, 5], 0.95));
        self::assertSame(99.0, BenchmarkReport::percentile(range(1, 100), 0.99));
    }

    public function test_only_timed_operation_queries_are_counted(): void
    {
        $count = 0;
        $sample = BenchmarkReport::sample(function () use (&$count): string {
            $count += 10;

            return 'fixture';
        }, function (string $input) use (&$count): string {
            $count += 3;

            return $input;
        }, function (string $result) use (&$count): int {
            self::assertSame('fixture', $result);
            $count += 20;

            return 1;
        }, function () use (&$count): array {
            return [$count, $count * 0.5];
        });
        self::assertSame(33, $count);
        self::assertSame(3, $sample['queries']);
        self::assertSame(1.5, $sample['query_ms']);
        self::assertSame(1, $sample['units']);
    }

    public function test_report_distinguishes_overlapping_workers_and_real_throughput(): void
    {
        $report = new BenchmarkReport(['suite' => 'test']);
        $sample = ['elapsed_ms' => 5.0, 'units' => 2, 'peak_extra_bytes' => 12, 'queries' => 6, 'query_ms' => 3.0];
        $report->add('normal', [], [$sample]);
        $report->add('overlapping', ['overlapping_worker_samples' => true], [$sample]);
        $file = tempnam(sys_get_temp_dir(), 'approval-bench-test-');
        self::assertIsString($file);
        ob_start();
        try {
            $report->write($file);
            $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            self::assertEquals(400.0, $data['cases'][0]['throughput_units_per_second']);
            self::assertEquals(3.0, $data['cases'][0]['queries_per_unit']);
            self::assertNull($data['cases'][1]['throughput_units_per_second']);
        } finally {
            ob_end_clean();
            unlink($file);
        }
    }
}
