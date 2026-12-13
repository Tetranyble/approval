<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DateTimeImmutable;
use Tetranyble\Approval\Application\Port\Out\Persistence\DelegationAuthorityRepository;
use Tetranyble\Approval\Domain\Delegation\AuthorityEvidence;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalGrant;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

class EloquentDelegationAuthorityRepository implements DelegationAuthorityRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function findForAction(
        string $workspaceId,
        string $scopeKey,
        string $workflowKey,
        string $stageKey,
        string $principalId,
        string $actorId,
        DateTimeImmutable $asOf
    ): array {
        $model = new ApprovalGrant;
        $model->setConnection($this->db->connectionName());
        $at = Utc::toDb($asOf);

        $query = $model->newQuery()
            ->where('workspace_id', $workspaceId)
            ->where('scope_key', $scopeKey)
            ->where('workflow_key', $workflowKey)
            ->where('principal_id', $principalId)
            ->where('delegate_id', $actorId)
            ->where(function ($q) use ($stageKey) {
                $q->whereNull('stage_key')->orWhere('stage_key', $stageKey);
            })
            ->where('valid_from', '<=', $at)
            ->where('valid_until', '>', $at)
            ->where(function ($q) use ($at) {
                $q->whereNull('revoked_at')->orWhere('revoked_at', '>', $at);
            })
            ->orderBy('id');
        $rows = ($this->db->connection()->transactionLevel() > 0 ? $query->lockForUpdate() : $query)->get();

        return $rows->map(static fn (ApprovalGrant $row): AuthorityEvidence => new AuthorityEvidence(
            id: $row->grant_id,
            source: DelegationMode::from($row->source),
            workspaceId: $row->workspace_id,
            scopeKey: $row->scope_key,
            workflowKey: $row->workflow_key,
            stageKey: $row->stage_key,
            principalId: $row->principal_id,
            delegateId: $row->delegate_id,
            authorizedBy: $row->authorized_by,
            validFrom: Utc::fromDb($row->getRawOriginal('valid_from')),
            validUntil: Utc::fromDb($row->getRawOriginal('valid_until')),
            revokedAt: Utc::fromDb($row->getRawOriginal('revoked_at')),
        ))->all();
    }
}
