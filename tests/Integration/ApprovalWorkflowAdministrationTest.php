<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Application\Configuration\GovernanceRequirements;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\Port\Out\Persistence\ConcurrencyConflict;
use Tetranyble\Approval\Application\Port\Out\WorkflowAdministrationGuard;
use Tetranyble\Approval\Application\Services\ApprovalWorkflowAdministrationService;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentPublishedWorkflowRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentWorkflowAdministrationRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Transactions\LaravelApprovalTransactionManager;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalWorkflowAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private ApprovalWorkflowAdministrationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ApprovalWorkflowAdministrationService(
            new EloquentWorkflowAdministrationRepository,
            new LaravelApprovalTransactionManager,
            new WorkflowCompiler(new GovernanceRequirements),
            new class implements WorkflowAdministrationGuard
            {
                public function assertCanManage(string $workspaceId, string $actorId, string $operation, ?string $workflowKey = null): void
                {
                    if ($actorId !== 'admin' || $workspaceId !== 'workspace-1') {
                        throw new DomainException('Management permission denied');
                    }
                }
            },
            new ApplicationTestClock(new DateTimeImmutable('2026-12-13T12:00:00Z')),
        );
    }

    private function stages(string $key = 'REVIEW'): array
    {
        return [[
            'key' => $key,
            'depends_on' => [],
            'authorization' => ['mode' => 'MANUAL'],
            'decision' => ['type' => 'ANY_ONE'],
            'assignment' => ['strategy' => 'USER', 'user_ids' => ['alice']],
            'coordination' => 'SEQUENTIAL',
            'rejection' => [['type' => 'ANY_REJECT']],
            'timeout' => [], 'delegation' => 'DISABLED',
            'sod' => [['type' => 'NO_SELF_APPROVAL']],
        ]];
    }

    public function test_create_update_validate_publish_retire_and_preserve_historical_version(): void
    {
        $draft = $this->service->createDraft('workspace-1', 'admin', 'LOAN', 'v1', $this->stages());
        self::assertSame(1, $draft->revision);
        self::assertSame('DRAFT', $draft->status);
        self::assertSame([], $this->service->validateDraft('workspace-1', 'admin', $draft->uuid));
        self::assertNull((new EloquentPublishedWorkflowRepository)->currentPublished('workspace-1', 'LOAN'));

        $updated = $this->service->updateDraft('workspace-1', 'admin', $draft->uuid, 1, $this->stages('CHECK'));
        self::assertSame(2, $updated->revision);
        self::assertNotSame($draft->contentHash, $updated->contentHash);
        $version = $this->service->publishDraft('workspace-1', 'admin', $draft->uuid, 2);
        self::assertTrue($version->isCurrent);
        self::assertSame('PUBLISHED', $this->service->findDraft('workspace-1', 'admin', $draft->uuid)->status);
        self::assertSame('v1', (new EloquentPublishedWorkflowRepository)->currentPublished('workspace-1', 'LOAN')->definition->versionId);
        self::assertSame($updated->contentHash, $version->contentHash);

        $retired = $this->service->retireVersion('workspace-1', 'admin', $version->uuid, 'ADMIN_REQUEST');
        self::assertFalse($retired->isCurrent);
        self::assertNull((new EloquentPublishedWorkflowRepository)->currentPublished('workspace-1', 'LOAN'));
        self::assertNotNull((new EloquentPublishedWorkflowRepository)->findPublished('workspace-1', 'LOAN', 'v1'));
        self::assertSame(1, DB::table('approval_workflows')->count());
        self::assertSame(4, DB::table('approval_workflow_admin_events')->count());
    }

    public function test_stale_draft_revision_and_published_mutation_are_refused(): void
    {
        $draft = $this->service->createDraft('workspace-1', 'admin', 'LOAN', 'v1', $this->stages());
        $this->service->updateDraft('workspace-1', 'admin', $draft->uuid, 1, $this->stages('CHECK'));
        try {
            $this->service->publishDraft('workspace-1', 'admin', $draft->uuid, 1);
            self::fail('Expected stale revision failure');
        } catch (DomainException) {
            self::assertDatabaseCount('approval_workflows', 0);
        }
        $this->service->publishDraft('workspace-1', 'admin', $draft->uuid, 2);
        $this->expectException(ConcurrencyConflict::class);
        $this->service->updateDraft('workspace-1', 'admin', $draft->uuid, 2, $this->stages());
    }

    public function test_draft_and_version_reads_are_workspace_scoped(): void
    {
        $draft = $this->service->createDraft('workspace-1', 'admin', 'LOAN', 'v1', $this->stages());
        self::assertNull((new EloquentWorkflowAdministrationRepository)->findDraft('workspace-2', $draft->uuid));
        self::assertCount(1, $this->service->drafts('workspace-1', 'admin', 'LOAN'));
        self::assertCount(0, $this->service->versions('workspace-1', 'admin', 'LOAN'));
        $this->expectException(DomainException::class);
        $this->service->drafts('workspace-1', 'viewer', null);
    }

    public function test_publishing_second_version_changes_active_pointer_without_mutating_old_version(): void
    {
        $draft1 = $this->service->createDraft('workspace-1', 'admin', 'LOAN', 'v1', $this->stages());
        $v1 = $this->service->publishDraft('workspace-1', 'admin', $draft1->uuid, 1);
        $draft2 = $this->service->createDraft('workspace-1', 'admin', 'LOAN', 'v2', $this->stages('SECOND'));
        $v2 = $this->service->publishDraft('workspace-1', 'admin', $draft2->uuid, 1);
        self::assertFalse($this->service->findVersion('workspace-1', 'admin', $v1->uuid)->isCurrent);
        self::assertTrue($this->service->findVersion('workspace-1', 'admin', $v2->uuid)->isCurrent);
        self::assertSame('v2', (new EloquentPublishedWorkflowRepository)->currentPublished('workspace-1', 'LOAN')->definition->versionId);
        self::assertNotNull((new EloquentPublishedWorkflowRepository)->findPublished('workspace-1', 'LOAN', 'v1'));
        self::assertSame(2, DB::table('approval_workflows')->count());
    }
}
