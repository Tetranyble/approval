<?php

namespace Tetranyble\Approval\Tests\Concurrency\Support;

use DateTimeImmutable;
use DomainException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tetranyble\Approval\Application\Commands\CastApprovalDecision;
use Tetranyble\Approval\Application\Commands\GrantApprovalDelegation;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Configuration\ApprovalRequestReconstitutor;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Application\Port\In\ApprovalDelegationAdministration;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowAdministration;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalRequestRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\BusinessExecutionRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ConcurrencyConflict;
use Tetranyble\Approval\Application\Port\Out\Persistence\GeneralOutboxDeliveryRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\PublishedWorkflowRepository;
use Tetranyble\Approval\Application\Services\ApprovalEventPersister;
use Tetranyble\Approval\Application\Services\ApprovalTimeoutProcessor;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;
use Tetranyble\Approval\Tests\TestCase;

/** Invoked explicitly by ProcessRace; never included in the ordinary test discovery. */
final class Worker extends TestCase
{
    public function test_worker(): void
    {
        $file = getenv('APPROVAL_CONCURRENCY_WORKER_FILE');
        if (! is_string($file) || ! is_file($file)) {
            self::fail('Concurrency worker requires its private input file');
        }
        self::assertContains(DB::connection()->getDriverName(), ['mysql', 'pgsql']);
        // Bound database waits without changing the server's transaction isolation.
        DB::statement(DB::connection()->getDriverName() === 'mysql'
            ? 'SET SESSION innodb_lock_wait_timeout = 15'
            : "SET lock_timeout = '15s'");
        $input = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $time = $input['time'] ?? Fixtures::TIME;
        Fixtures::bind($this->app, $time);
        $now = new DateTimeImmutable($time);
        $arrived = false;
        $barrier = static function () use ($file, &$arrived): void {
            if ($arrived) {
                return;
            }
            $arrived = true;
            file_put_contents($file.'.ready', 'ready');
            $deadline = microtime(true) + 25;
            while (! is_file(dirname($file).'/release')) {
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('Concurrency barrier timed out');
                }
                clearstatcache();
                usleep(10000);
            }
        };
        if ($input['operation'] === 'cas') {
            // Capture the same committed storage version in two independent
            // transactions. Release both read locks before the write barrier.
            $repository = $this->app->make(ApprovalRequestRepository::class);
            $stored = DB::transaction(fn () => $repository->findForUpdate(Fixtures::WORKSPACE, $input['request']));
            self::assertNotNull($stored);
            $published = $this->app->make(PublishedWorkflowRepository::class)->findPublished(Fixtures::WORKSPACE, 'LOAN', 'v1');
            self::assertNotNull($published);
            $compiled = $this->app->make(WorkflowCompiler::class)->compile($published->definition);
            $request = $this->app->make(ApprovalRequestReconstitutor::class)->restore($compiled, $stored->snapshot);
            $request->cancel('TEST_CANCEL', $now);
            $barrier();
        } elseif (isset($input['barrier_query'])) {
            DB::listen(static function (QueryExecuted $event) use ($input, $barrier): void {
                $sql = strtolower(ltrim($event->sql));
                if (str_starts_with($sql, 'select') && str_contains($sql, $input['barrier_query'])) {
                    $barrier();
                }
            });
        } else {
            $barrier();
        }

        // Optional measurements for the development-only benchmark suite.
        $measure = ($input['benchmark'] ?? false) === true;
        $queries = 0;
        $queryMs = 0.0;
        if ($measure) {
            DB::listen(static function (QueryExecuted $event) use (&$queries, &$queryMs): void {
                $queries++;
                $queryMs += (float) $event->time;
            });
            memory_reset_peak_usage();
        }
        $memory = memory_get_usage();
        $started = hrtime(true);
        try {
            $result = match ($input['operation']) {
                'cas' => DB::transaction(function () use ($repository, $request, $stored): int {
                    $version = $repository->update($request->snapshot(), $stored->storageVersion);
                    $this->app->make(ApprovalEventPersister::class)->persist($request);

                    return $version;
                }),
                'submit' => $this->app->make(ApprovalApplication::class)->submit(new SubmitApproval(
                    Fixtures::WORKSPACE, 'LOAN', 'loan', 'loan-race', 'requester', $input['key'],
                )),
                'vote' => $this->app->make(ApprovalApplication::class)->castDecision(new CastApprovalDecision(
                    Fixtures::WORKSPACE, $input['request'], 'REVIEW', $input['actor'], $input['actor'],
                    Vote::APPROVE, $input['key'],
                )),
                'timeout' => $this->app->make(ApprovalTimeoutProcessor::class)->processDue(),
                'publish' => $this->app->make(ApprovalWorkflowAdministration::class)->publishDraft(
                    Fixtures::WORKSPACE, 'admin', $input['draft'], 1,
                ),
                'grant' => $this->app->make(ApprovalDelegationAdministration::class)->grant(new GrantApprovalDelegation(
                    Fixtures::WORKSPACE, 'admin', 'branch:ikeja', 'LOAN', 'REVIEW', 'alice', 'bob',
                    DelegationMode::EXPLICIT, $now->modify('+1 hour'), $now->modify('+1 day'), $input['key'], 'ON_LEAVE',
                )),
                'business_project' => $this->app->make(BusinessExecutionRepository::class)->project(10, $now),
                'business_claim' => array_map(static fn ($lease) => ['row' => $lease->rowId, 'token' => $lease->token],
                    $this->app->make(BusinessExecutionRepository::class)->claim($now, 1, 120)),
                'claim' => array_map(static fn ($lease) => ['uuid' => $lease->uuid, 'token' => $lease->leaseToken],
                    $this->app->make(GeneralOutboxDeliveryRepository::class)->claim($now, 1, 120)),
                default => throw new RuntimeException('Unknown worker operation'),
            };
            $output = ['kind' => 'success', 'result' => $result];
        } catch (ConcurrencyConflict|DomainException $exception) {
            $output = ['kind' => 'conflict', 'exception' => $exception::class, 'message' => $exception->getMessage()];
        } catch (UniqueConstraintViolationException $exception) {
            // Deliberately surfaced as distinct from an application-level replay.
            // The parent accepts this only in the same-command submission test.
            if ($input['operation'] !== 'submit' || ! str_contains(strtolower($exception->getSql()), 'approval_commands')) {
                throw $exception;
            }
            $output = ['kind' => 'unique_violation'];
        }
        if ($measure) {
            $output['benchmark'] = [
                'elapsed_ms' => (hrtime(true) - $started) / 1e6,
                'units' => 1,
                'peak_extra_bytes' => max(0, memory_get_peak_usage() - $memory),
                'queries' => $queries,
                'query_ms' => $queryMs,
            ];
        }
        self::assertTrue($arrived, 'Worker did not reach its configured query barrier');
        file_put_contents($file.'.result', json_encode($output, JSON_THROW_ON_ERROR));
    }
}
