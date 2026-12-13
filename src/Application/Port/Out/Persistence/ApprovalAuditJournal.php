<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use Tetranyble\Approval\Application\Port\Out\Persistence\Records\AuditEntry;

interface ApprovalAuditJournal
{
    /**
     * Append-only.
     * Unique: workspace, request, event sequence.
     */
    public function append(AuditEntry $entry): void;
}
