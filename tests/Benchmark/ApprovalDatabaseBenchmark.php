<?php

namespace Tetranyble\Approval\Tests\Benchmark;

use DomainException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Tetranyble\Approval\Application\Commands\CastApprovalDecision;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\DTO\ApprovalOutboxEvent;
use Tetranyble\Approval\Application\DTO\ApprovedBusinessAction;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Application\Port\In\ApprovalQueries;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowAdministration;
use Tetranyble\Approval\Application\Port\Out\ApprovalEventPublisher;
use Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovedBusinessActionHandler;
use Tetranyble\Approval\Application\Services\ApprovalBusinessExecutionWorker;
use Tetranyble\Approval\Application\Services\ApprovalGeneralOutboxDispatcher;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Tests\Benchmark\Support\BenchmarkReport;
use Tetranyble\Approval\Tests\Concurrency\Support\Fixtures;
use Tetranyble\Approval\Tests\Concurrency\Support\ProcessRace;
use Tetranyble\Approval\Tests\TestCase;

/** Explicitly invoked, disposable database only. No outer test transaction. */
final class ApprovalDatabaseBenchmark extends TestCase
{
    private bool $migrated = false;

    private int $next = 0;

    private int $queries = 0;

    private float $queryMs = 0.0;

    private ApprovalApplication $approval;

    protected function tearDown(): void
    {
        try {
            if ($this->migrated) {
                $this->artisan('migrate:reset', ['--force' => true])->assertExitCode(0);
            }
        } finally {
            parent::tearDown();
        }
    }

    private function submission(): SubmitApproval
    {
        $id = 'benchmark-'.(++$this->next);

        return new SubmitApproval(Fixtures::WORKSPACE, 'LOAN', 'loan', $id, 'requester', 'submit-'.$id);
    }

    private function submit(): string
    {
        $result = $this->approval->submit($this->submission());
        self::assertSame(ApprovalRequestStatus::IN_PROGRESS, $result->status);

        return $result->requestId;
    }

    private function vote(string $request, string $actor): CastApprovalDecision
    {
        return new CastApprovalDecision(Fixtures::WORKSPACE, $request, 'REVIEW', $actor, $actor, Vote::APPROVE, 'vote-'.$request.'-'.$actor);
    }

    private function sample(callable $prepare, callable $operation, callable $verify): array
    {
        return BenchmarkReport::sample($prepare, $operation, $verify, fn () => [$this->queries, $this->queryMs]);
    }

    private function repeat(BenchmarkReport $report, string $name, array $workload, int $count, callable $prepare, callable $operation, callable $verify): void
    {
        $this->sample($prepare, $operation, $verify); // one excluded warmup
        $samples = [];
        for ($i = 0; $i < $count; $i++) {
            $samples[] = $this->sample($prepare, $operation, $verify);
        }
        $report->add($name, $workload, $samples);
    }

    public function test_database_benchmark(): void
    {
        if (getenv('BENCHMARK_DATABASE') !== '1') {
            self::markTestSkipped('Run the benchmark explicitly with BENCHMARK_DATABASE=1.');
        }
        // The inherited TestCase rejects non-disposable external DB names and requires opt-in.
        // Never use migrate:fresh. Require a completely empty schema (or an empty migration ledger).
        foreach (Schema::getTables() as $table) {
            if ($table['name'] !== 'migrations' || DB::table('migrations')->count() !== 0) {
                self::fail('Benchmark requires an empty disposable database. No tables were modified.');
            }
        }
        $samples = BenchmarkReport::integer('BENCHMARK_SAMPLES', 30, 5, 1000);
        $rows = BenchmarkReport::integer('BENCHMARK_INBOX_ROWS', 1000, 100, 100000);
        $batch = BenchmarkReport::integer('BENCHMARK_BATCH_SIZE', 100, 1, 1000);
        $rounds = BenchmarkReport::integer('BENCHMARK_CONCURRENT_ROUNDS', 5, 0, 100);
        $driver = DB::connection()->getDriverName();
        $isolation = match ($driver) {
            'mysql' => DB::selectOne('SELECT @@transaction_isolation AS isolation_level')->isolation_level,
            'pgsql' => DB::selectOne("SELECT current_setting('transaction_isolation') AS isolation_level")->isolation_level,
            default => 'SQLite; not comparable to server locking',
        };
        $report = new BenchmarkReport([...BenchmarkReport::environment(), 'suite' => 'database', 'database' => $driver,
            'database_version' => DB::connection()->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION), 'isolation' => $isolation,
            'laravel_version' => $this->app->version(),
            'seed_pending_requests' => $rows, 'samples_per_case' => $samples, 'batch_size' => $batch,
            'concurrent_rounds_requested' => $rounds, 'concurrent_rounds_executed' => $driver === 'sqlite' ? 0 : $rounds,
            'host_integrations' => 'deterministic test guards/runtime; in-memory publisher and business handler; no network I/O',
            'query_timing' => 'Laravel QueryExecuted elapsed; includes driver/network/wait overhead, not isolated lock wait']);
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->migrated = true;
        Fixtures::bind($this->app);
        $this->app->instance(ApprovalReadAccessGuard::class, new class implements ApprovalReadAccessGuard
        {
            public function assertCanList(string $workspaceId, string $actorId): void
            {
                if ($workspaceId !== Fixtures::WORKSPACE || $actorId !== 'alice') {
                    throw new DomainException('Benchmark fixture access denied');
                }
            }

            public function assertCanView(ApprovalRequestIdentity $identity, string $actorId): void
            {
                $this->assertCanList($identity->workspaceId, $actorId);
            }

            public function assertCanViewHistory(ApprovalRequestIdentity $identity, string $actorId): void
            {
                $this->assertCanView($identity, $actorId);
            }

            public function assertCanViewInbox(string $workspaceId, string $actorId): void
            {
                $this->assertCanList($workspaceId, $actorId);
            }

            public function canViewExceptionTask(ApprovalRequestIdentity $identity, string $stageKey, string $handlerKey, string $ruleKey, int $ruleVersion, string $actorId): bool
            {
                return false;
            }
        });
        $admin = $this->app->make(ApprovalWorkflowAdministration::class);
        $draft = $admin->createDraft(Fixtures::WORKSPACE, 'admin', 'LOAN', 'v1', Fixtures::stages());
        $admin->publishDraft(Fixtures::WORKSPACE, 'admin', $draft->uuid, 1);
        $this->approval = $this->app->make(ApprovalApplication::class);
        $query = $this->app->make(ApprovalQueries::class);
        // Count, do not store SQL or parameters. No unbounded Laravel query log.
        DB::listen(function (QueryExecuted $event): void {
            $this->queries++;
            $this->queryMs += (float) $event->time;
        });
        $first = '';
        for ($i = 0; $i < $rows; $i++) {
            $id = $this->submit();
            if ($i === 0) {
                $first = $id;
            }
        }
        $base = ['initial_pending_requests' => $rows, 'stages' => 1, 'voters' => 2, 'quorum' => 'ALL'];
        $verify = static function ($result, ApprovalRequestStatus $status): int {
            self::assertSame($status, $result->status);
            self::assertFalse($result->replayed);

            return 1;
        };
        $this->repeat($report, 'approval.submit', $base, $samples, fn () => $this->submission(),
            fn ($command) => $this->approval->submit($command), static fn ($result) => $verify($result, ApprovalRequestStatus::IN_PROGRESS));
        $this->repeat($report, 'decision.first_vote', $base, $samples, fn () => $this->vote($this->submit(), 'alice'),
            fn ($command) => $this->approval->castDecision($command), static function ($result) use ($verify): int {
                self::assertTrue($result->decisionRecorded);

                return $verify($result, ApprovalRequestStatus::IN_PROGRESS);
            });
        $this->repeat($report, 'decision.final_vote', $base, $samples, function () {
            $request = $this->submit();
            $this->approval->castDecision($this->vote($request, 'alice'));

            return $this->vote($request, 'bob');
        }, fn ($command) => $this->approval->castDecision($command), static function ($result) use ($verify): int {
            self::assertTrue($result->decisionRecorded);

            return $verify($result, ApprovalRequestStatus::AUTHORIZED);
        });
        // Measure both initial and cursor pages of the actual guarded inbox query.
        $page = $query->inbox(Fixtures::WORKSPACE, 'alice', null, 50);
        self::assertCount(50, $page['items']);
        self::assertNotNull($page['next_cursor']);
        $inbox = [...$base, 'approval_rows_at_measurement' => DB::table('approvals')->count(), 'page_size' => 50];
        foreach (['first' => null, 'next' => $page['next_cursor']] as $kind => $cursor) {
            $this->repeat($report, 'inbox.'.$kind.'_page', $inbox, $samples, static fn () => $cursor,
                static fn ($before) => $query->inbox(Fixtures::WORKSPACE, 'alice', $before, 50), static function ($result): int {
                    self::assertCount(50, $result['items']);
                    self::assertSame(['alice'], array_values(array_unique(array_column($result['items'], 'principal_id'))));

                    return 1;
                });
        }
        $this->repeat($report, 'approval.read_detail', $base, $samples, static fn () => $first,
            static fn ($request) => $query->find(Fixtures::WORKSPACE, $request, 'alice'), static function ($result): int {
                self::assertNotNull($result);
                self::assertCount(1, $result['stages']);

                return 1;
            });
        if ($driver !== 'sqlite' && $rounds > 0) {
            $wall = $workers = [];
            for ($i = 0; $i < $rounds; $i++) {
                $wall[] = BenchmarkReport::sample(fn () => $this->submit(), static fn ($request) => ProcessRace::run(
                    ['operation' => 'vote', 'request' => $request, 'actor' => 'alice', 'key' => 'race-a-'.$request, 'benchmark' => true],
                    ['operation' => 'vote', 'request' => $request, 'actor' => 'bob', 'key' => 'race-b-'.$request, 'benchmark' => true],
                ), static function ($result, $request) use (&$workers): int {
                    self::assertSame(['success', 'success'], array_column($result, 'kind'), json_encode($result));
                    self::assertSame('AUTHORIZED', DB::table('approvals')->where('request_id', $request)->value('status'));
                    $rowId = DB::table('approvals')->where('request_id', $request)->value('id');
                    self::assertSame(2, DB::table('approval_votes')->where('approval_id', $rowId)->count());
                    self::assertSame(1, DB::table('approval_outbox')->where('aggregate_id', $request)->where('event_type', 'REQUEST_AUTHORIZED')->count());
                    foreach ($result as $worker) {
                        $workers[] = $worker['benchmark'];
                    }

                    return 2;
                });
            }
            $report->add('concurrent.two_votes.wall', [...$base, 'includes_process_startup' => true, 'workers' => 2], $wall, 'votes');
            $report->add('concurrent.two_votes.worker', [...$base, 'includes_process_startup' => false, 'workers' => 2,
                'overlapping_worker_samples' => true, 'throughput_note' => 'overlapping worker durations; throughput is reported only in the wall-clock case'], $workers, 'votes');
        }
        // A test transport deliberately does not perform email, SMS, broker or downstream I/O.
        $publisher = new class implements ApprovalEventPublisher
        {
            public int $published = 0;

            public function publish(ApprovalOutboxEvent $event): void
            {
                $this->published++;
            }
        };
        $this->app->instance(ApprovalEventPublisher::class, $publisher);
        $dispatcher = $this->app->make(ApprovalGeneralOutboxDispatcher::class);
        $pending = DB::table('approval_outbox')->whereNull('published_at')->where('event_type', 'not like', 'APPROVAL_TIMEOUT%')->count();
        $samplesOutbox = [];
        while ($pending > 0) {
            $sample = $this->sample(static fn () => null, static fn () => $dispatcher->dispatch($batch), static function ($result): int {
                self::assertSame([], $result['errors']);
                self::assertGreaterThan(0, $result['published'], 'Outbox made no progress');

                return $result['published'];
            });
            $samplesOutbox[] = $sample;
            $pending -= $sample['units'];
        }
        self::assertSame(0, $pending);
        self::assertSame($publisher->published, array_sum(array_column($samplesOutbox, 'units')));
        self::assertSame(0, DB::table('approval_outbox')->whereNull('published_at')->where('event_type', 'not like', 'APPROVAL_TIMEOUT%')->count());
        $report->add('outbox.drain', ['batch_limit' => $batch, 'publisher' => 'in-memory test transport', 'initial_events' => $publisher->published], $samplesOutbox, 'events');
        $handler = new class implements ApprovedBusinessActionHandler
        {
            public int $executed = 0;

            public function workflowKey(): string
            {
                return 'LOAN';
            }

            public function execute(ApprovedBusinessAction $action): void
            {
                $this->executed++;
            }
        };
        $this->app->instance($handler::class, $handler);
        $this->app->tag($handler::class, 'approval.business.handlers');
        $worker = $this->app->make(ApprovalBusinessExecutionWorker::class);
        $remaining = DB::table('approvals')->where('status', 'AUTHORIZED')->count();
        $businessSamples = [];
        while ($remaining > 0) {
            $sample = $this->sample(static fn () => null, static fn () => $worker->process($batch), static function ($result): int {
                self::assertSame([], $result['errors']);
                self::assertGreaterThan(0, $result['succeeded'], 'Business worker made no progress');

                return $result['succeeded'];
            });
            $businessSamples[] = $sample;
            $remaining -= $sample['units'];
        }
        self::assertSame(0, $remaining);
        self::assertSame($handler->executed, DB::table('approval_business_executions')->where('status', 'SUCCEEDED')->count());
        $report->add('business.project_and_execute', ['batch_limit' => $batch, 'handler' => 'in-memory test handler'], $businessSamples, 'executions');
        $report->write(getenv('BENCHMARK_OUTPUT') ?: 'benchmark-database.json');
    }
}
