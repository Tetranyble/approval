<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DateTimeImmutable;
use DomainException;
use Illuminate\Database\Query\Builder;
use Tetranyble\Approval\Application\Commands\GrantApprovalDelegation;
use Tetranyble\Approval\Application\DTO\DelegationEventRecord;
use Tetranyble\Approval\Application\DTO\DelegationGrantRecord;
use Tetranyble\Approval\Application\Port\Out\Persistence\DelegationAdministrationRepository;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

class EloquentDelegationAdministrationRepository implements DelegationAdministrationRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function lockScope(GrantApprovalDelegation $command): void
    {
        $this->db->requireTransaction();
        $scopeHash = $this->scopeHash($command->workspaceId, $command->scopeKey, $command->workflowKey, $command->principalId, $command->delegateId);
        $this->db->connection()->table('approval_delegation_locks')->insertOrIgnore([
            ...PublicColumns::forWorkspace($command->workspaceId),
            'scope_hash' => $scopeHash,
        ]);
        $locked = $this->db->connection()->table('approval_delegation_locks')
            ->where('workspace_id', $command->workspaceId)
            ->where('scope_hash', $scopeHash)
            ->lockForUpdate()->first();
        if ($locked === null) {
            throw new DomainException('Could not acquire delegation uniqueness lock');
        }
    }

    public function replay(string $workspaceId, string $commandKey, string $fingerprint): ?DelegationGrantRecord
    {
        $this->db->requireTransaction();
        $event = $this->db->connection()->table('approval_grant_events')
            ->where('workspace_id', $workspaceId)->where('command_key', $commandKey)->first();
        if ($event === null) {
            return null;
        }
        if ($event->workspace_id !== $workspaceId || $event->command_key !== $commandKey ||
            ! hash_equals((string) $event->fingerprint, $fingerprint)) {
            throw new DomainException('Delegation command key reused with different content');
        }

        return $this->find($workspaceId, (string) $event->grant_uuid)
            ?? throw new DomainException('Delegation command receipt points to a missing grant');
    }

    public function create(GrantApprovalDelegation $command, string $fingerprint, DateTimeImmutable $now): DelegationGrantRecord
    {
        $this->db->requireTransaction();
        $db = $this->db->connection();
        $overlap = $db->table('approval_grants')
            ->where('workspace_id', $command->workspaceId)
            ->where('scope_key', $command->scopeKey)
            ->where('workflow_key', $command->workflowKey)
            ->where('principal_id', $command->principalId)
            ->where('delegate_id', $command->delegateId)
            ->where(function (Builder $query) use ($command): void {
                $query->whereNull('stage_key')
                    ->orWhere('stage_key', $command->stageKey);
                if ($command->stageKey === null) {
                    $query->orWhereNotNull('stage_key');
                }
            })
            ->where('valid_from', '<', Utc::toDb($command->validUntil))
            ->where('valid_until', '>', Utc::toDb($command->validFrom))
            ->where(function (Builder $query) use ($command): void {
                $query->whereNull('revoked_at')
                    ->orWhere('revoked_at', '>', Utc::toDb($command->validFrom));
            })
            ->lockForUpdate()->first(['id']);
        if ($overlap !== null) {
            throw new DomainException('An overlapping delegation already exists for this scope and stage');
        }
        $uuid = (string) str()->ulid();
        $db->table('approval_grants')->insert([
            'uuid' => $uuid,
            'workspace_id' => $command->workspaceId,
            'grant_id' => bin2hex(random_bytes(16)),
            'source' => $command->source->value,
            'scope_key' => $command->scopeKey,
            'workflow_key' => $command->workflowKey,
            'stage_key' => $command->stageKey,
            'principal_id' => $command->principalId,
            'delegate_id' => $command->delegateId,
            'authorized_by' => $command->actorId,
            'valid_from' => Utc::toDb($command->validFrom),
            'valid_until' => Utc::toDb($command->validUntil),
            'revoked_at' => null,
        ]);
        $this->audit($command->workspaceId, $uuid, $command->actorId, 'GRANTED', $command->reasonCode, $command->commandKey, $fingerprint, $now);

        return $this->find($command->workspaceId, $uuid)
            ?? throw new DomainException('Committed delegation is unavailable');
    }

    public function find(string $workspaceId, string $uuid, bool $forUpdate = false): ?DelegationGrantRecord
    {
        $query = $this->db->connection()->table('approval_grants')
            ->where('workspace_id', $workspaceId)->where('uuid', $uuid);
        if ($forUpdate) {
            $this->db->requireTransaction();
            $query->lockForUpdate();
        }
        $row = $query->first();

        return $row === null || $row->workspace_id !== $workspaceId || $row->uuid !== $uuid ? null : self::map($row);
    }

    public function revoke(string $workspaceId, string $uuid, string $actorId, string $reasonCode, string $commandKey, string $fingerprint, DateTimeImmutable $now): DelegationGrantRecord
    {
        $this->db->requireTransaction();
        $changed = $this->db->connection()->table('approval_grants')
            ->where('workspace_id', $workspaceId)->where('uuid', $uuid)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => Utc::toDb($now)]);
        if ($changed !== 1) {
            throw new DomainException('Delegation grant is already revoked or unavailable');
        }
        $this->audit($workspaceId, $uuid, $actorId, 'REVOKED', $reasonCode, $commandKey, $fingerprint, $now);

        return $this->find($workspaceId, $uuid)
            ?? throw new DomainException('Revoked delegation is unavailable');
    }

    public function history(string $workspaceId, string $uuid, int $limit): array
    {
        $rows = $this->db->connection()->table('approval_grant_events')
            ->where('workspace_id', $workspaceId)->where('grant_uuid', $uuid)
            ->orderByDesc('id')->limit($limit)->get();

        return $rows->map(static fn ($row): DelegationEventRecord => new DelegationEventRecord(
            $row->uuid, $row->event_type, $row->actor_id, $row->reason_code,
            Utc::fromDb($row->occurred_at),
        ))->all();
    }

    public function list(string $workspaceId, ?string $workflowKey, int $limit): array
    {
        $rows = $this->db->connection()->table('approval_grants')
            ->where('workspace_id', $workspaceId)
            ->when($workflowKey !== null, static fn (Builder $query) => $query->where('workflow_key', $workflowKey))
            ->orderByDesc('id')->limit($limit)->get();

        return $rows->filter(static fn ($row): bool => $row->workspace_id === $workspaceId && ($workflowKey === null || $row->workflow_key === $workflowKey))
            ->values()->map(static fn ($row): DelegationGrantRecord => self::map($row))->all();
    }

    private function audit(string $workspaceId, string $uuid, string $actorId, string $event, string $reasonCode, string $commandKey, string $fingerprint, DateTimeImmutable $now): void
    {
        $this->db->connection()->table('approval_grant_events')->insert([
            ...PublicColumns::forWorkspace($workspaceId),
            'grant_uuid' => $uuid,
            'event_type' => $event,
            'actor_id' => $actorId,
            'reason_code' => $reasonCode,
            'command_key' => $commandKey,
            'fingerprint' => $fingerprint,
            'occurred_at' => Utc::toDb($now),
        ]);
    }

    private function scopeHash(string $workspaceId, string $scopeKey, string $workflowKey, string $principalId, string $delegateId): string
    {
        return hash('sha256', json_encode([$workspaceId, $scopeKey, $workflowKey, $principalId, $delegateId], JSON_THROW_ON_ERROR));
    }

    private static function map(object $row): DelegationGrantRecord
    {
        return new DelegationGrantRecord(
            uuid: $row->uuid,
            workspaceId: $row->workspace_id,
            scopeKey: $row->scope_key,
            workflowKey: $row->workflow_key,
            stageKey: $row->stage_key,
            principalId: $row->principal_id,
            delegateId: $row->delegate_id,
            source: DelegationMode::from($row->source),
            validFrom: Utc::fromDb($row->valid_from),
            validUntil: Utc::fromDb($row->valid_until),
            revokedAt: Utc::fromDb($row->revoked_at),
        );
    }
}
