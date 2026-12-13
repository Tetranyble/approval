<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\Port\Out\Persistence\ConcurrencyConflict;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\ApprovalAssignmentSnapshot;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\ApprovalSlot;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\AuditEntry;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\CommandReceipt;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\OutboxMessage;
use Tetranyble\Approval\Domain\Assignment\AssignmentStrategy;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;
use Tetranyble\Approval\Domain\Request\ApprovalDecision;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Request\ApprovalRequestSnapshot;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;
use Tetranyble\Approval\Domain\Routing\StageState;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalAssignmentRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalAuditJournal;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalCommandReceiptRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalOutbox;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalRequestRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentDelegationAuthorityRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentPublishedWorkflowRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Transactions\LaravelApprovalTransactionManager;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private LaravelApprovalTransactionManager $transactions;

    private EloquentApprovalRequestRepository $requests;

    protected function setUp(): void
    {
        parent::setUp();
        $this->transactions = new LaravelApprovalTransactionManager;
        $this->requests = new EloquentApprovalRequestRepository;
    }

    private function at(string $value = '2026-12-12T12:00:00.000000+00:00'): DateTimeImmutable
    {
        return new DateTimeImmutable($value);
    }

    private function snapshot(
        string $requestId = 'request-1',
        int $revision = 2,
        array $votes = [],
    ): ApprovalRequestSnapshot {
        return new ApprovalRequestSnapshot(
            identity: new ApprovalRequestIdentity(
                $requestId, 'workspace-A', 'LOAN', 'version-1',
                'loan', 'loan-1', 'requester', 'maker'
            ),
            workflowContentHash: str_repeat('a', 64),
            routingFacts: new RoutingFacts(['riskHigh' => false]),
            status: ApprovalRequestStatus::IN_PROGRESS,
            stageStates: ['REVIEW' => StageState::ACTIVE, 'FINAL' => StageState::WAITING],
            activatedAt: ['REVIEW' => $this->at()],
            expiryAt: [],
            decisions: $votes,
            domainRevision: $revision,
            lastChangedAt: $this->at('2026-12-12T12:01:00.000000+00:00'),
        );
    }

    private function vote(string $id, string $principal, string $actor): ApprovalDecision
    {
        return new ApprovalDecision(
            id: $id,
            stageKey: 'REVIEW',
            principalId: $principal,
            actorId: $actor,
            vote: Vote::APPROVE,
            decidedAt: $this->at('2026-12-12T12:00:30.000000+00:00'),
            delegationEvidenceId: $principal === $actor ? null : 'grant-1',
            delegationMode: $principal === $actor ? null : DelegationMode::EXPLICIT,
        );
    }

    public function test_insert_restore_update_and_optimistic_concurrency(): void
    {
        $initial = $this->snapshot();
        $this->transactions->transaction(function () use ($initial): void {
            self::assertSame(1, $this->requests->insert($initial));
            $stored = $this->requests->findForUpdate('workspace-A', 'request-1');
            self::assertNotNull($stored);
            self::assertSame(1, $stored->storageVersion);
            self::assertSame(StageState::ACTIVE, $stored->snapshot->stageStates['REVIEW']);
            self::assertSame([], $stored->snapshot->decisions);
        });

        $updated = $this->snapshot(revision: 3, votes: [$this->vote('d1', 'alice', 'alice')]);
        $this->transactions->transaction(function () use ($updated): void {
            self::assertSame(2, $this->requests->update($updated, 1));
        });

        $this->transactions->transaction(function (): void {
            $stored = $this->requests->findForUpdate('workspace-A', 'request-1');
            self::assertSame(2, $stored->storageVersion);
            self::assertSame(3, $stored->snapshot->domainRevision);
            self::assertCount(1, $stored->snapshot->decisions);
            self::assertSame('alice', $stored->snapshot->decisions[0]->actorId);
        });

        $this->expectException(ConcurrencyConflict::class);
        $this->transactions->transaction(function () use ($updated): void {
            $this->requests->update($updated, 1);
        });
    }

    public function test_committed_vote_cannot_be_removed(): void
    {
        $this->transactions->transaction(function (): void {
            $this->requests->insert($this->snapshot(
                revision: 3, votes: [$this->vote('d1', 'alice', 'alice')]
            ));
        });

        $this->expectException(DomainException::class);
        $this->transactions->transaction(function (): void {
            $this->requests->update($this->snapshot(revision: 4), 1);
        });
    }

    public function test_database_enforces_one_actual_actor_per_stage(): void
    {
        try {
            $this->transactions->transaction(function (): void {
                $this->requests->insert($this->snapshot(
                    votes: [
                        $this->vote('d1', 'alice', 'delegate'),
                        $this->vote('d2', 'bob', 'delegate'),
                    ]
                ));
            });
            self::fail('Expected unique key violation');
        } catch (QueryException) {
            self::assertDatabaseCount('approvals', 0);
            self::assertDatabaseCount('approval_stages', 0);
            self::assertDatabaseCount('approval_votes', 0);
        }
    }

    public function test_assignment_snapshot_is_immutable_and_idempotent(): void
    {
        $this->transactions->transaction(fn () => $this->requests->insert($this->snapshot()));
        $repo = new EloquentApprovalAssignmentRepository;
        $assignment = new ApprovalAssignmentSnapshot(
            requestId: 'request-1', stageKey: 'REVIEW', workspaceId: 'workspace-A',
            workflowVersionId: 'version-1', scopeKey: 'branch:ikeja',
            strategy: AssignmentStrategy::USER, resolvedAt: $this->at(),
            businessOrdered: true, provenanceHash: str_repeat('b', 64),
            slots: [new ApprovalSlot('alice', 1, 0)]
        );
        $this->transactions->transaction(function () use ($repo, $assignment): void {
            $repo->insertIfAbsent($assignment);
            $repo->insertIfAbsent($assignment);
        });
        self::assertSame('alice', $repo->findForStage('workspace-A', 'request-1', 'REVIEW')->slots[0]->principalId);
        self::assertDatabaseCount('approval_assignments', 1);

        $this->expectException(DomainException::class);
        $other = new ApprovalAssignmentSnapshot(
            'request-1', 'REVIEW', 'workspace-A', 'version-1', 'branch:ikeja',
            AssignmentStrategy::USER, $this->at(), true, str_repeat('b', 64),
            [new ApprovalSlot('alice', 2, 0)]
        );
        $this->transactions->transaction(fn () => $repo->insertIfAbsent($other));
    }

    public function test_published_workflow_hash_is_verified(): void
    {
        $raw = [
            'workspace_id' => 'workspace-A', 'workflow_key' => 'LOAN',
            'version_id' => 'version-1', 'stages' => [['key' => 'REVIEW']],
        ];
        $definition = WorkflowDefinition::fromArray($raw);
        DB::table('approval_workflows')->insert([
            'uuid' => (string) str()->ulid(),
            'workspace_id' => 'workspace-A', 'workflow_key' => 'LOAN',
            'version_id' => 'version-1',
            'definition' => json_encode($raw, JSON_THROW_ON_ERROR),
            'content_hash' => $definition->contentHash,
            'published_at' => '2026-12-12 12:00:00.000000',
        ]);

        $repo = new EloquentPublishedWorkflowRepository;
        self::assertSame(
            $definition->contentHash,
            $repo->findPublished('workspace-A', 'LOAN', 'version-1')->definition->contentHash
        );
        self::assertNull($repo->findPublished('workspace-B', 'LOAN', 'version-1'));

        DB::table('approval_workflows')->update(['content_hash' => str_repeat('0', 64)]);
        $this->expectException(DomainException::class);
        $repo->findPublished('workspace-A', 'LOAN', 'version-1');
    }

    public function test_audit_outbox_and_command_receipt_roll_back_together(): void
    {
        $audit = new EloquentApprovalAuditJournal;
        $outbox = new EloquentApprovalOutbox;
        $commands = new EloquentApprovalCommandReceiptRepository;

        try {
            $this->transactions->transaction(function () use ($audit, $outbox, $commands): void {
                $this->requests->insert($this->snapshot());
                $audit->append(new AuditEntry('workspace-A', 'request-1', 1, 'REQUEST_SUBMITTED', $this->at(), []));
                $outbox->append(new OutboxMessage(
                    'message-1', 'workspace-A', 'request-1', 'REQUEST_SUBMITTED',
                    'request-1:1', [], $this->at()
                ));
                $commands->insert(new CommandReceipt(
                    'workspace-A', 'command-1', str_repeat('e', 64), 'request-1'
                ));
                throw new DomainException('Force atomic rollback');
            });
            self::fail('Expected forced rollback');
        } catch (DomainException $e) {
            self::assertSame('Force atomic rollback', $e->getMessage());
        }

        foreach (['approvals', 'approval_audits', 'approval_outbox', 'approval_commands'] as $table) {
            self::assertDatabaseCount($table, 0);
        }
    }

    public function test_delegation_query_enforces_scope_and_validity(): void
    {
        DB::table('approval_grants')->insert([
            'uuid' => (string) str()->ulid(),
            'grant_id' => 'grant-1', 'source' => 'EXPLICIT', 'workspace_id' => 'workspace-A',
            'scope_key' => 'branch:ikeja', 'workflow_key' => 'LOAN', 'stage_key' => 'REVIEW',
            'principal_id' => 'alice', 'delegate_id' => 'carol', 'authorized_by' => 'admin',
            'valid_from' => '2026-12-12 10:00:00.000000',
            'valid_until' => '2026-12-13 10:00:00.000000',
            'revoked_at' => null,
        ]);
        $repo = new EloquentDelegationAuthorityRepository;
        self::assertCount(1, $repo->findForAction(
            'workspace-A', 'branch:ikeja', 'LOAN', 'REVIEW', 'alice', 'carol', $this->at()
        ));
        self::assertSame([], $repo->findForAction(
            'workspace-B', 'branch:ikeja', 'LOAN', 'REVIEW', 'alice', 'carol', $this->at()
        ));
        self::assertSame([], $repo->findForAction(
            'workspace-A', 'branch:lekki', 'LOAN', 'REVIEW', 'alice', 'carol', $this->at()
        ));
        self::assertSame([], $repo->findForAction(
            'workspace-A', 'branch:ikeja', 'LOAN', 'REVIEW', 'alice', 'carol',
            $this->at('2026-12-13T10:00:00+00:00')
        ));
    }
}
