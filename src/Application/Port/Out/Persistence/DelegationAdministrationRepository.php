<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use DateTimeImmutable;
use Tetranyble\Approval\Application\Commands\GrantApprovalDelegation;
use Tetranyble\Approval\Application\DTO\DelegationEventRecord;
use Tetranyble\Approval\Application\DTO\DelegationGrantRecord;

interface DelegationAdministrationRepository
{
    /** Locks the uniqueness scope for overlapping grants; must be called inside a transaction. */
    public function lockScope(GrantApprovalDelegation $command): void;

    /** Returns an existing command's grant; rejects conflicting fingerprints. */
    public function replay(string $workspaceId, string $commandKey, string $fingerprint): ?DelegationGrantRecord;

    public function create(GrantApprovalDelegation $command, string $fingerprint, DateTimeImmutable $now): DelegationGrantRecord;

    public function find(string $workspaceId, string $uuid, bool $forUpdate = false): ?DelegationGrantRecord;

    public function revoke(string $workspaceId, string $uuid, string $actorId, string $reasonCode, string $commandKey, string $fingerprint, DateTimeImmutable $now): DelegationGrantRecord;

    /** @return list<DelegationEventRecord> */
    public function history(string $workspaceId, string $uuid, int $limit): array;

    /** @return list<DelegationGrantRecord> */
    public function list(string $workspaceId, ?string $workflowKey, int $limit): array;
}
