<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use DateTimeImmutable;
use Tetranyble\Approval\Domain\Delegation\AuthorityEvidence;

interface DelegationAuthorityRepository
{
    /**
     * Return all matching trusted evidence.
     * Do not hide overlapping grants: the Category 7
     * evaluator must detect ambiguous authority.
     *
     * @return list<AuthorityEvidence>
     */
    public function findForAction(
        string $workspaceId,
        string $scopeKey,
        string $workflowKey,
        string $stageKey,
        string $principalId,
        string $actorId,
        DateTimeImmutable $asOf,
    ): array;
}
