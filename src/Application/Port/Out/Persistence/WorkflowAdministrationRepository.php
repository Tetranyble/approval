<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use DateTimeImmutable;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\DTO\WorkflowDraftRecord;
use Tetranyble\Approval\Application\DTO\WorkflowVersionRecord;

interface WorkflowAdministrationRepository
{
    public function createDraft(WorkflowDefinition $definition, string $actorId, DateTimeImmutable $at): WorkflowDraftRecord;

    public function findDraft(string $workspaceId, string $uuid): ?WorkflowDraftRecord;

    public function replaceDraft(
        WorkflowDefinition $definition, string $uuid, int $expectedRevision,
        string $actorId, DateTimeImmutable $at
    ): WorkflowDraftRecord;

    public function publishDraft(
        string $workspaceId, string $draftUuid, int $expectedRevision,
        string $actorId, DateTimeImmutable $at
    ): WorkflowVersionRecord;

    public function retireCurrent(
        string $workspaceId, string $publishedUuid, string $actorId,
        string $reasonCode, DateTimeImmutable $at
    ): WorkflowVersionRecord;

    public function findVersion(string $workspaceId, string $uuid): ?WorkflowVersionRecord;

    /** @return list<WorkflowDraftRecord> */
    public function drafts(string $workspaceId, ?string $workflowKey, int $limit = 50): array;

    /** @return list<WorkflowVersionRecord> */
    public function versions(string $workspaceId, ?string $workflowKey, int $limit = 50): array;
}
