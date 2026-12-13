<?php

namespace Tetranyble\Approval\Application\Services;

use DateInterval;
use DomainException;
use InvalidArgumentException;
use Tetranyble\Approval\Application\Commands\GrantApprovalDelegation;
use Tetranyble\Approval\Application\Commands\RevokeApprovalDelegation;
use Tetranyble\Approval\Application\DTO\DelegationGrantRecord;
use Tetranyble\Approval\Application\Port\In\ApprovalDelegationAdministration;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\ApprovalDelegationAdministrationGuard;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalTransactionManager;
use Tetranyble\Approval\Application\Port\Out\Persistence\DelegationAdministrationRepository;

readonly class ApprovalDelegationAdministrationService implements ApprovalDelegationAdministration
{
    public function __construct(
        private DelegationAdministrationRepository $repository,
        private ApprovalTransactionManager $transactions,
        private ApprovalDelegationAdministrationGuard $guard,
        private ApprovalClock $clock,
    ) {}

    public function grant(GrantApprovalDelegation $command): DelegationGrantRecord
    {
        $this->guard->assertCanManage($command->workspaceId, $command->actorId, 'GRANT', $command->workflowKey, $command->principalId, $command->delegateId);
        $fingerprint = $this->fingerprint('GRANT', [
            $command->workspaceId, $command->actorId, $command->scopeKey, $command->workflowKey, $command->stageKey,
            $command->principalId, $command->delegateId, $command->source->value,
            $command->validFrom->format('U.u'), $command->validUntil->format('U.u'), $command->reasonCode,
        ]);

        return $this->transactions->transaction(function () use ($command, $fingerprint): DelegationGrantRecord {
            if ($record = $this->repository->replay($command->workspaceId, $command->commandKey, $fingerprint)) {
                return $record;
            }
            $now = $this->clock->now();
            if ($command->validFrom < $now->sub(new DateInterval('PT60S')) || $command->validUntil <= $now) {
                throw new DomainException('Delegations cannot be established retroactively or already expired');
            }
            $this->repository->lockScope($command);
            // Re-check after acquiring the scope lock for concurrent command replays.
            if ($record = $this->repository->replay($command->workspaceId, $command->commandKey, $fingerprint)) {
                return $record;
            }

            return $this->repository->create($command, $fingerprint, $now);
        });
    }

    public function revoke(RevokeApprovalDelegation $command): DelegationGrantRecord
    {
        $this->guard->assertCanManage($command->workspaceId, $command->actorId, 'REVOKE');
        $fingerprint = $this->fingerprint('REVOKE', [$command->workspaceId, $command->actorId, $command->grantUuid, $command->reasonCode]);

        return $this->transactions->transaction(function () use ($command, $fingerprint): DelegationGrantRecord {
            $grant = $this->repository->find($command->workspaceId, $command->grantUuid, true)
                ?? throw new DomainException('Delegation grant not found');
            $this->guard->assertCanManage($command->workspaceId, $command->actorId, 'REVOKE', $grant->workflowKey, $grant->principalId, $grant->delegateId);
            if ($record = $this->repository->replay($command->workspaceId, $command->commandKey, $fingerprint)) {
                return $record;
            }

            return $this->repository->revoke($command->workspaceId, $command->grantUuid, $command->actorId, $command->reasonCode, $command->commandKey, $fingerprint, $this->clock->now());
        });
    }

    public function find(string $workspaceId, string $actorId, string $uuid): ?DelegationGrantRecord
    {
        $this->guard->assertCanManage($workspaceId, $actorId, 'READ');
        $grant = $this->repository->find($workspaceId, $uuid);
        if ($grant !== null) {
            $this->guard->assertCanManage($workspaceId, $actorId, 'READ', $grant->workflowKey, $grant->principalId, $grant->delegateId);
        }

        return $grant;
    }

    public function history(string $workspaceId, string $actorId, string $uuid, int $limit = 50): array
    {
        if ($limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('History page size must be between 1 and 100');
        }
        $grant = $this->find($workspaceId, $actorId, $uuid)
            ?? throw new DomainException('Delegation grant not found');
        $this->guard->assertCanManage($workspaceId, $actorId, 'READ_HISTORY', $grant->workflowKey, $grant->principalId, $grant->delegateId);

        return $this->repository->history($workspaceId, $uuid, $limit);
    }

    public function list(string $workspaceId, string $actorId, ?string $workflowKey = null, int $limit = 50): array
    {
        if ($limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('Delegation page size must be between 1 and 100');
        }
        // Host must enforce workspace-wide list permission when no workflow is provided.
        $this->guard->assertCanManage($workspaceId, $actorId, 'LIST', $workflowKey);

        return $this->repository->list($workspaceId, $workflowKey, $limit);
    }

    private function fingerprint(string $operation, array $data): string
    {
        return hash('sha256', json_encode([$operation, $data], JSON_THROW_ON_ERROR));
    }
}
