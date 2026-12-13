<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DomainException;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalOutbox;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\OutboxMessage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

class EloquentApprovalOutbox implements ApprovalOutbox
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function append(OutboxMessage $message): void
    {
        $this->db->requireTransaction();
        $exists = $this->db->connection()->table('approvals')
            ->where('workspace_id', $message->workspaceId)
            ->where('request_id', $message->aggregateId)
            ->exists();

        if (! $exists) {
            throw new DomainException('Outbox aggregate does not exist in workspace');
        }

        // Unique keys make duplicate delivery requests fail rather than overwriting.
        $this->db->connection()->table('approval_outbox')->insert([
            ...PublicColumns::forWorkspace($message->workspaceId),
            'message_id' => $message->id,
            'aggregate_id' => $message->aggregateId,
            'event_type' => $message->eventType,
            'idempotency_key' => $message->idempotencyKey,
            'payload' => json_encode($message->payload, JSON_THROW_ON_ERROR),
            'occurred_at' => Utc::toDb($message->occurredAt),
        ]);
    }
}
