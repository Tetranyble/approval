<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DomainException;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalCommandReceiptRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\CommandReceipt;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;

class EloquentApprovalCommandReceiptRepository implements ApprovalCommandReceiptRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function find(string $workspaceId, string $commandKey): ?CommandReceipt
    {
        $record = $this->db->connection()->table('approval_commands')
            ->where('workspace_id', $workspaceId)
            ->where('command_key', $commandKey)
            ->first();

        return $record === null ? null : new CommandReceipt(
            workspaceId: $record->workspace_id,
            commandKey: $record->command_key,
            requestFingerprint: $record->request_fingerprint,
            resultRequestId: $record->result_request_id,
        );
    }

    public function insert(CommandReceipt $receipt): void
    {
        $this->db->requireTransaction();
        if (! preg_match('/^[0-9a-f]{64}$/D', $receipt->requestFingerprint)) {
            throw new DomainException('Command fingerprint must be SHA-256 hex');
        }
        $exists = $this->db->connection()->table('approvals')
            ->where('workspace_id', $receipt->workspaceId)
            ->where('request_id', $receipt->resultRequestId)
            ->exists();
        if (! $exists) {
            throw new DomainException('Command receipt references unknown approval');
        }
        $this->db->connection()->table('approval_commands')->insert([
            ...PublicColumns::forWorkspace($receipt->workspaceId),
            'command_key' => $receipt->commandKey,
            'request_fingerprint' => $receipt->requestFingerprint,
            'result_request_id' => $receipt->resultRequestId,
        ]);
    }
}
