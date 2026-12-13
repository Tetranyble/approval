<?php

namespace Tetranyble\Approval\Application\Port\In;

use Tetranyble\Approval\Application\Commands\GrantApprovalDelegation;
use Tetranyble\Approval\Application\Commands\RevokeApprovalDelegation;
use Tetranyble\Approval\Application\DTO\DelegationEventRecord;
use Tetranyble\Approval\Application\DTO\DelegationGrantRecord;

interface ApprovalDelegationAdministration
{
    public function grant(GrantApprovalDelegation $command): DelegationGrantRecord;

    public function revoke(RevokeApprovalDelegation $command): DelegationGrantRecord;

    public function find(string $workspaceId, string $actorId, string $uuid): ?DelegationGrantRecord;

    /** @return list<DelegationEventRecord> */
    public function history(string $workspaceId, string $actorId, string $uuid, int $limit = 50): array;

    /** @return list<DelegationGrantRecord> */
    public function list(string $workspaceId, string $actorId, ?string $workflowKey = null, int $limit = 50): array;
}
