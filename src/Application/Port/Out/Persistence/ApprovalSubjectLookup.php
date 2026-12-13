<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

interface ApprovalSubjectLookup
{
    /**
     * Internal request IDs, newest first. Null workflow searches all subject workflows.
     * Never return IDs to an HTTP response.
     *
     * @return list<string>
     */
    public function requestIds(
        string $workspaceId,
        string $subjectType,
        string $subjectId,
        ?string $workflowKey,
        int $limit,
    ): array;
}
