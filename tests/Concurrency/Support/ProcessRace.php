<?php

namespace Tetranyble\Approval\Tests\Concurrency\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

final class ProcessRace
{
    /** @return list<array<string, mixed>> */
    public static function run(array ...$operations): array
    {
        $root = dirname(__DIR__, 3);
        $dir = sys_get_temp_dir().'/approval-race-'.bin2hex(random_bytes(12));
        if (! mkdir($dir, 0700)) {
            throw new RuntimeException('Cannot create concurrency barrier directory');
        }
        $config = DB::connection()->getConfig();
        $environment = [
            'APP_ENV' => 'testing',
            'APPROVAL_TEST_ALLOW_EXTERNAL_DB' => 'true',
            'APPROVAL_TEST_DB_CONNECTION' => (string) $config['driver'],
            'APPROVAL_TEST_DB_DATABASE' => (string) $config['database'],
            'APPROVAL_TEST_DB_HOST' => (string) $config['host'],
            'APPROVAL_TEST_DB_PORT' => (string) $config['port'],
            'APPROVAL_TEST_DB_USERNAME' => (string) $config['username'],
            'APPROVAL_TEST_DB_PASSWORD' => (string) $config['password'],
        ];
        $processes = [];
        $files = [];
        try {
            foreach ($operations as $index => $operation) {
                $file = $dir.'/worker-'.$index.'.json';
                file_put_contents($file, json_encode($operation, JSON_THROW_ON_ERROR));
                $files[] = $file;
                $process = new Process([
                    PHP_BINARY, $root.'/vendor/bin/phpunit', '--no-configuration',
                    '--bootstrap', $root.'/tests/bootstrap.php', '--do-not-cache-result',
                    __DIR__.'/Worker.php',
                ], $root, [...$environment, 'APPROVAL_CONCURRENCY_WORKER_FILE' => $file], timeout: 60);
                $processes[] = $process;
                $process->start();
            }
            $deadline = microtime(true) + 25;
            do {
                clearstatcache();
                $ready = count(array_filter($files, static fn (string $file): bool => is_file($file.'.ready')));
                if ($ready === count($files)) {
                    break;
                }
                foreach ($processes as $process) {
                    if (! $process->isRunning()) {
                        throw new RuntimeException('Worker exited before barrier: '.$process->getOutput().' '.$process->getErrorOutput());
                    }
                }
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('Workers did not reach barrier');
                }
                usleep(10000);
            } while (true);
            file_put_contents($dir.'/release', 'go');
            $results = [];
            foreach ($processes as $index => $process) {
                $process->wait();
                if (! $process->isSuccessful() || ! is_file($files[$index].'.result')) {
                    throw new RuntimeException('Worker failed: '.$process->getOutput().' '.$process->getErrorOutput());
                }
                $results[] = json_decode((string) file_get_contents($files[$index].'.result'), true, 512, JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(0.1);
                }
            }
            foreach (glob($dir.'/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }
}
