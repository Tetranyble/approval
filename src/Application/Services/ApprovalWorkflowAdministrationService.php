<?php

namespace Tetranyble\Approval\Application\Services;

use DomainException;
use InvalidArgumentException;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\Configuration\WorkflowValidator;
use Tetranyble\Approval\Application\DTO\WorkflowDraftRecord;
use Tetranyble\Approval\Application\DTO\WorkflowVersionRecord;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowAdministration;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalTransactionManager;
use Tetranyble\Approval\Application\Port\Out\Persistence\WorkflowAdministrationRepository;
use Tetranyble\Approval\Application\Port\Out\WorkflowAdministrationGuard;

readonly class ApprovalWorkflowAdministrationService implements ApprovalWorkflowAdministration
{
    public function __construct(
        private WorkflowAdministrationRepository $repository,
        private ApprovalTransactionManager $transactions,
        private WorkflowCompiler $compiler,
        private WorkflowAdministrationGuard $access,
        private ApprovalClock $clock,
    ) {}

    public function createDraft(string $workspaceId, string $actorId, string $workflowKey, string $versionId, array $stages): WorkflowDraftRecord
    {
        $this->access->assertCanManage($workspaceId, $actorId, 'CREATE_DRAFT', $workflowKey);
        $definition = $this->definition($workspaceId, $workflowKey, $versionId, $stages);

        return $this->transactions->transaction(
            fn () => $this->repository->createDraft($definition, $actorId, $this->clock->now())
        );
    }

    public function updateDraft(string $workspaceId, string $actorId, string $uuid, int $expectedRevision, array $stages): WorkflowDraftRecord
    {
        $this->access->assertCanManage($workspaceId, $actorId, 'UPDATE_DRAFT');

        return $this->transactions->transaction(function () use ($workspaceId, $actorId, $uuid, $expectedRevision, $stages): WorkflowDraftRecord {
            $existing = $this->repository->findDraft($workspaceId, $uuid)
                ?? throw new DomainException('Workflow draft not found');
            $this->access->assertCanManage($workspaceId, $actorId, 'UPDATE_DRAFT', $existing->workflowKey);

            return $this->repository->replaceDraft(
                $this->definition($workspaceId, $existing->workflowKey, $existing->versionId, $stages),
                $uuid, $expectedRevision, $actorId, $this->clock->now()
            );
        });
    }

    public function validateDraft(string $workspaceId, string $actorId, string $uuid): array
    {
        $this->access->assertCanManage($workspaceId, $actorId, 'VALIDATE_DRAFT');
        $draft = $this->repository->findDraft($workspaceId, $uuid)
            ?? throw new DomainException('Workflow draft not found');
        $this->access->assertCanManage($workspaceId, $actorId, 'VALIDATE_DRAFT', $draft->workflowKey);

        return (new WorkflowValidator($this->compiler))->validate(WorkflowDefinition::fromArray($draft->definition));
    }

    public function publishDraft(string $workspaceId, string $actorId, string $uuid, int $expectedRevision): WorkflowVersionRecord
    {
        $this->access->assertCanManage($workspaceId, $actorId, 'PUBLISH');

        return $this->transactions->transaction(function () use ($workspaceId, $actorId, $uuid, $expectedRevision): WorkflowVersionRecord {
            $draft = $this->repository->findDraft($workspaceId, $uuid)
                ?? throw new DomainException('Workflow draft not found');
            $this->access->assertCanManage($workspaceId, $actorId, 'PUBLISH', $draft->workflowKey);
            if ($draft->status !== 'DRAFT' || $draft->revision !== $expectedRevision) {
                throw new DomainException('Draft is published or its revision has changed');
            }
            $definition = WorkflowDefinition::fromArray($draft->definition);
            if (! hash_equals($draft->contentHash, $definition->contentHash)) {
                throw new DomainException('Stored draft content hash mismatch');
            }
            // A published workflow MUST be compiled with the registered governance settings.
            $this->compiler->compile($definition);

            return $this->repository->publishDraft($workspaceId, $uuid, $expectedRevision, $actorId, $this->clock->now());
        });
    }

    public function retireVersion(string $workspaceId, string $actorId, string $uuid, string $reasonCode): WorkflowVersionRecord
    {
        $this->access->assertCanManage($workspaceId, $actorId, 'RETIRE');
        if (! preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $reasonCode)) {
            throw new InvalidArgumentException('Retirement requires a reason code');
        }

        return $this->transactions->transaction(function () use ($workspaceId, $actorId, $uuid, $reasonCode): WorkflowVersionRecord {
            $version = $this->repository->findVersion($workspaceId, $uuid)
                ?? throw new DomainException('Published workflow version not found');
            $this->access->assertCanManage($workspaceId, $actorId, 'RETIRE', $version->workflowKey);

            return $this->repository->retireCurrent($workspaceId, $uuid, $actorId, $reasonCode, $this->clock->now());
        });
    }

    public function findDraft(string $workspaceId, string $actorId, string $uuid): ?WorkflowDraftRecord
    {
        $this->access->assertCanManage($workspaceId, $actorId, 'READ_DRAFT');
        $result = $this->repository->findDraft($workspaceId, $uuid);
        if ($result !== null) {
            $this->access->assertCanManage($workspaceId, $actorId, 'READ_DRAFT', $result->workflowKey);
        }

        return $result;
    }

    public function findVersion(string $workspaceId, string $actorId, string $uuid): ?WorkflowVersionRecord
    {
        $this->access->assertCanManage($workspaceId, $actorId, 'READ_VERSION');
        $result = $this->repository->findVersion($workspaceId, $uuid);
        if ($result !== null) {
            $this->access->assertCanManage($workspaceId, $actorId, 'READ_VERSION', $result->workflowKey);
        }

        return $result;
    }

    public function drafts(string $workspaceId, string $actorId, ?string $workflowKey, int $limit = 50): array
    {
        $this->access->assertCanManage($workspaceId, $actorId, 'LIST_DRAFTS', $workflowKey);

        return $this->repository->drafts($workspaceId, $workflowKey, $this->limit($limit));
    }

    public function versions(string $workspaceId, string $actorId, ?string $workflowKey, int $limit = 50): array
    {
        $this->access->assertCanManage($workspaceId, $actorId, 'LIST_VERSIONS', $workflowKey);

        return $this->repository->versions($workspaceId, $workflowKey, $this->limit($limit));
    }

    private function definition(string $workspaceId, string $workflowKey, string $versionId, array $stages): WorkflowDefinition
    {
        return WorkflowDefinition::fromArray([
            'workspace_id' => $workspaceId,
            'workflow_key' => $workflowKey,
            'version_id' => $versionId,
            'stages' => $stages,
        ]);
    }

    private function limit(int $limit): int
    {
        if ($limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('Workflow listing limit must be between 1 and 100');
        }

        return $limit;
    }
}
