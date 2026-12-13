<?php

namespace Tetranyble\Approval\Application\Port\In;

use Tetranyble\Approval\Application\DTO\WorkflowDraftRecord;
use Tetranyble\Approval\Application\DTO\WorkflowVersionRecord;

interface ApprovalWorkflowAdministration
{
    public function createDraft(string $workspaceId, string $actorId, string $workflowKey, string $versionId, array $stages): WorkflowDraftRecord;

    public function updateDraft(string $workspaceId, string $actorId, string $uuid, int $expectedRevision, array $stages): WorkflowDraftRecord;

    /** @return list<string> */
    public function validateDraft(string $workspaceId, string $actorId, string $uuid): array;

    public function publishDraft(string $workspaceId, string $actorId, string $uuid, int $expectedRevision): WorkflowVersionRecord;

    public function retireVersion(string $workspaceId, string $actorId, string $uuid, string $reasonCode): WorkflowVersionRecord;

    public function findDraft(string $workspaceId, string $actorId, string $uuid): ?WorkflowDraftRecord;

    public function findVersion(string $workspaceId, string $actorId, string $uuid): ?WorkflowVersionRecord;

    public function drafts(string $workspaceId, string $actorId, ?string $workflowKey, int $limit = 50): array;

    public function versions(string $workspaceId, string $actorId, ?string $workflowKey, int $limit = 50): array;
}
