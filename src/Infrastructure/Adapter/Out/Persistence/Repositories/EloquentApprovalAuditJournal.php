<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DomainException;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalAuditJournal;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\AuditEntry;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

class EloquentApprovalAuditJournal implements ApprovalAuditJournal
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function append(AuditEntry $entry): void
    {
        $this->db->requireTransaction();
        $root = $this->db->connection()->table('approvals')
            ->where('workspace_id', $entry->workspaceId)
            ->where('request_id', $entry->requestId)
            ->lockForUpdate()->first();

        if ($root === null || $root->workspace_id !== $entry->workspaceId || $root->request_id !== $entry->requestId) {
            throw new DomainException('Audit entry references unknown approval');
        }
        $current = (int) $this->db->connection()->table('approval_audits')
            ->where('approval_id', $root->id)->orderByDesc('event_sequence')
            ->lockForUpdate()->value('event_sequence');
        if (
            $entry->eventSequence !== $current + 1 ||
            $entry->eventSequence > (int) $root->domain_revision
        ) {
            throw new DomainException('Audit sequence is missing, duplicated or ahead of aggregate');
        }

        $this->db->connection()->table('approval_audits')->insert([
            'approval_id' => $root->id,
            ...PublicColumns::forWorkspace($entry->workspaceId),
            'event_sequence' => $entry->eventSequence,
            'event_type' => $entry->eventType,
            'occurred_at' => Utc::toDb($entry->occurredAt),
            'payload' => json_encode($entry->payload, JSON_THROW_ON_ERROR),
        ]);
    }
}
