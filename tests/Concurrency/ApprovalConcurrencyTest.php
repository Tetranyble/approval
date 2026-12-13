<?php

namespace Tetranyble\Approval\Tests\Concurrency;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowAdministration;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalOutbox;
use Tetranyble\Approval\Application\Port\Out\Persistence\ConcurrencyConflict;
use Tetranyble\Approval\Application\Port\Out\Persistence\GeneralOutboxDeliveryRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\OutboxMessage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalOutboxMessage;
use Tetranyble\Approval\Tests\Concurrency\Support\Fixtures;
use Tetranyble\Approval\Tests\Concurrency\Support\ProcessRace;
use Tetranyble\Approval\Tests\TestCase;

/** Real server databases only. No RefreshDatabase: workers must see committed rows. */
final class ApprovalConcurrencyTest extends TestCase
{
    private bool $migrated = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'pgsql'], true)) {
            self::markTestSkipped('Concurrency suite requires a disposable MySQL or PostgreSQL database.');
        }
        // TestCase already requires explicit external-DB opt-in and a *_test or
        // *_testing name. No migration runs until that validation has succeeded.
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        $this->migrated = true;
        Fixtures::bind($this->app);
    }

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

    private function publish(bool $all = true, bool $expires = false): void
    {
        $admin = $this->app->make(ApprovalWorkflowAdministration::class);
        $draft = $admin->createDraft(Fixtures::WORKSPACE, 'admin', 'LOAN', 'v1', Fixtures::stages($all, $expires));
        $admin->publishDraft(Fixtures::WORKSPACE, 'admin', $draft->uuid, 1);
    }

    private function submit(string $key = 'submit-1'): string
    {
        return $this->app->make(ApprovalApplication::class)->submit(new SubmitApproval(
            Fixtures::WORKSPACE, 'LOAN', 'loan', 'loan-race', 'requester', $key,
        ))->requestId;
    }

    private function vote(string $request, string $actor, string $key, ?string $time = null): array
    {
        return [
            'operation' => 'vote', 'request' => $request, 'actor' => $actor, 'key' => $key,
            'time' => $time ?? Fixtures::TIME,
        ];
    }

    private function assertConsistentJournal(): void
    {
        $revision = (int) DB::table('approvals')->value('domain_revision');
        self::assertGreaterThan(0, $revision);
        self::assertSame(range(1, $revision), DB::table('approval_audits')->orderBy('event_sequence')
            ->pluck('event_sequence')->map(static fn ($value) => (int) $value)->all());
        self::assertSame($revision, DB::table('approval_outbox')->count());
    }

    public function test_parallel_votes_do_not_lose_a_decision(): void
    {
        $this->publish();
        $request = $this->submit();
        $results = ProcessRace::run($this->vote($request, 'alice', 'vote-a'), $this->vote($request, 'bob', 'vote-b'));
        self::assertSame(['success', 'success'], array_column($results, 'kind'), json_encode($results));
        self::assertSame(['alice', 'bob'], DB::table('approval_votes')->orderBy('principal_id')->pluck('principal_id')->all());
        self::assertSame('AUTHORIZED', DB::table('approvals')->value('status'));
        self::assertSame(3, (int) DB::table('approvals')->value('storage_version'));
        self::assertSame(3, DB::table('approval_commands')->count());
        self::assertSame(1, DB::table('approval_outbox')->where('event_type', 'REQUEST_AUTHORIZED')->count());
        $this->assertConsistentJournal();
    }

    public function test_competing_votes_for_one_slot_commit_only_once(): void
    {
        $this->publish(false);
        $request = $this->submit();
        $results = ProcessRace::run($this->vote($request, 'alice', 'vote-a'), $this->vote($request, 'alice', 'vote-b'));
        $kinds = array_column($results, 'kind');
        sort($kinds);
        self::assertSame(['conflict', 'success'], $kinds, json_encode($results));
        self::assertSame(1, DB::table('approval_votes')->count());
        self::assertSame('AUTHORIZED', DB::table('approvals')->value('status'));
        self::assertSame(2, DB::table('approval_commands')->count());
        $this->assertConsistentJournal();
    }

    public function test_stale_storage_version_cannot_overwrite_a_committed_snapshot(): void
    {
        $this->publish();
        $request = $this->submit();
        $command = ['operation' => 'cas', 'request' => $request];
        $results = ProcessRace::run($command, $command);
        $kinds = array_column($results, 'kind');
        sort($kinds);
        self::assertSame(['conflict', 'success'], $kinds, json_encode($results));
        $conflict = array_values(array_filter($results, static fn (array $result): bool => $result['kind'] === 'conflict'))[0];
        self::assertSame(ConcurrencyConflict::class, $conflict['exception']);
        self::assertSame('CANCELLED', DB::table('approvals')->value('status'));
        self::assertSame(2, (int) DB::table('approvals')->value('storage_version'));
        $this->assertConsistentJournal();
    }

    public function test_simultaneous_identical_submissions_commit_once_and_retry_replays(): void
    {
        $this->publish();
        $command = ['operation' => 'submit', 'key' => 'same-command', 'barrier_query' => 'approval_commands'];
        $results = ProcessRace::run($command, $command);
        $kinds = array_column($results, 'kind');
        self::assertContains('success', $kinds, json_encode($results));
        foreach ($kinds as $kind) {
            self::assertContains($kind, ['success', 'unique_violation'], json_encode($results));
        }
        self::assertSame(1, DB::table('approvals')->count());
        self::assertSame(1, DB::table('approval_assignments')->count());
        self::assertSame(1, DB::table('approval_commands')->count());
        $retry = $this->app->make(ApprovalApplication::class)->submit(new SubmitApproval(
            Fixtures::WORKSPACE, 'LOAN', 'loan', 'loan-race', 'requester', 'same-command',
        ));
        self::assertTrue($retry->replayed);
        self::assertSame(DB::table('approvals')->value('request_id'), $retry->requestId);
        $this->assertConsistentJournal();
    }

    public function test_due_expiry_and_late_vote_never_authorize(): void
    {
        $this->publish(false, true);
        $request = $this->submit();
        $time = (new DateTimeImmutable(Fixtures::TIME))->modify('+60 seconds')->format(DATE_ATOM);
        $results = ProcessRace::run(
            $this->vote($request, 'alice', 'late-vote', $time),
            ['operation' => 'timeout', 'time' => $time],
        );
        self::assertContains($results[0]['kind'], ['success', 'conflict'], json_encode($results));
        self::assertSame('success', $results[1]['kind'], json_encode($results));
        self::assertSame([], $results[1]['result']['errors']);
        self::assertSame('EXPIRED', DB::table('approvals')->value('status'));
        self::assertSame(0, DB::table('approval_votes')->count());
        self::assertSame(0, DB::table('approval_outbox')->where('event_type', 'REQUEST_AUTHORIZED')->count());
        self::assertSame('EXECUTED', DB::table('approval_timeout_actions')->where('action_id', 'deadline')->value('status'));
        self::assertSame(2, (int) DB::table('approvals')->value('storage_version'));
        $this->assertConsistentJournal();
    }

    public function test_competing_workflow_publishers_cannot_publish_same_draft_twice(): void
    {
        $admin = $this->app->make(ApprovalWorkflowAdministration::class);
        $draft = $admin->createDraft(Fixtures::WORKSPACE, 'admin', 'LOAN', 'v1', Fixtures::stages());
        $command = ['operation' => 'publish', 'draft' => $draft->uuid, 'barrier_query' => 'approval_workflow_drafts'];
        $results = ProcessRace::run($command, $command);
        $kinds = array_column($results, 'kind');
        sort($kinds);
        self::assertSame(['conflict', 'success'], $kinds, json_encode($results));
        self::assertSame(1, DB::table('approval_workflows')->count());
        self::assertSame(1, DB::table('approval_workflow_heads')->count());
        self::assertSame('PUBLISHED', DB::table('approval_workflow_drafts')->value('status'));
        self::assertSame(1, DB::table('approval_workflow_admin_events')->where('operation', 'VERSION_PUBLISHED')->count());
    }

    public function test_overlapping_grants_are_serialized(): void
    {
        $results = ProcessRace::run(
            ['operation' => 'grant', 'key' => 'grant-1'],
            ['operation' => 'grant', 'key' => 'grant-2'],
        );
        $kinds = array_column($results, 'kind');
        sort($kinds);
        self::assertSame(['conflict', 'success'], $kinds, json_encode($results));
        self::assertSame(1, DB::table('approval_grants')->count());
        self::assertSame(1, DB::table('approval_grant_events')->count());
    }

    public function test_competing_outbox_workers_do_not_share_an_active_lease(): void
    {
        $this->publish();
        $this->submit();
        $results = ProcessRace::run(['operation' => 'claim'], ['operation' => 'claim']);
        self::assertSame(['success', 'success'], array_column($results, 'kind'), json_encode($results));
        $leases = array_merge($results[0]['result'], $results[1]['result']);
        // The second event belongs to the same request; it must remain blocked.
        self::assertCount(1, $leases);
        self::assertSame(1, DB::table('approval_outbox')->whereNotNull('lock_token')->count());
        self::assertSame($leases[0]['token'], DB::table('approval_outbox')->where('uuid', $leases[0]['uuid'])->value('lock_token'));
        $now = new DateTimeImmutable(Fixtures::TIME);
        $repository = $this->app->make(GeneralOutboxDeliveryRepository::class);
        self::assertSame([], $repository->claim($now, 10, 120));
        $reclaimed = $repository->claim($now->modify('+121 seconds'), 10, 120);
        self::assertCount(1, $reclaimed);
        self::assertSame($leases[0]['uuid'], $reclaimed[0]->uuid);
        self::assertNotSame($leases[0]['token'], $reclaimed[0]->leaseToken);
    }

    public function test_business_projection_and_claim_are_single_owner(): void
    {
        $request = Approval::factory()->authorized()->create(['workspace_id' => Fixtures::WORKSPACE]);
        ApprovalOutboxMessage::factory()->forApproval($request)->create(['event_type' => 'REQUEST_AUTHORIZED']);
        $projection = ['operation' => 'business_project'];
        $results = ProcessRace::run($projection, $projection);
        self::assertSame(['success', 'success'], array_column($results, 'kind'), json_encode($results));
        self::assertSame(1, array_sum(array_column($results, 'result')));
        self::assertSame(1, DB::table('approval_business_executions')->count());
        $claim = ['operation' => 'business_claim'];
        $results = ProcessRace::run($claim, $claim);
        self::assertSame(['success', 'success'], array_column($results, 'kind'), json_encode($results));
        self::assertCount(1, array_merge($results[0]['result'], $results[1]['result']));
        self::assertSame('AUTHORIZED', $request->fresh()->status);
        self::assertSame('PENDING', DB::table('approval_business_executions')->value('status'));
        self::assertSame(1, (int) DB::table('approval_business_executions')->value('attempts'));
    }

    public function test_outbox_failure_rolls_back_request_and_all_dependent_records(): void
    {
        $this->publish(true, true);
        $real = $this->app->make(ApprovalOutbox::class);
        $this->app->instance(ApprovalOutbox::class, new class($real) implements ApprovalOutbox
        {
            private int $writes = 0;

            public function __construct(private ApprovalOutbox $real) {}

            public function append(OutboxMessage $message): void
            {
                $this->real->append($message);
                if (++$this->writes === 2) {
                    throw new RuntimeException('Injected failure after real outbox insert');
                }
            }
        });
        try {
            $this->submit();
            self::fail('Submission should have rolled back');
        } catch (RuntimeException $exception) {
            self::assertSame('Injected failure after real outbox insert', $exception->getMessage());
        }
        foreach (['approvals', 'approval_stages', 'approval_assignments', 'approval_assignment_slots', 'approval_timeout_actions', 'approval_audits', 'approval_outbox', 'approval_commands'] as $table) {
            self::assertSame(0, DB::table($table)->count(), $table.' was not rolled back');
        }
        $this->app->instance(ApprovalOutbox::class, $real);
        $this->submit();
        self::assertSame(1, DB::table('approvals')->count());
        $this->assertConsistentJournal();
    }
}
