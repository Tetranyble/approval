<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DateInterval;
use DateTimeImmutable;
use DomainException;
use Illuminate\Database\Query\Builder;
use Tetranyble\Approval\Application\DTO\ApprovedBusinessAction;
use Tetranyble\Approval\Application\DTO\BusinessExecutionLease;
use Tetranyble\Approval\Application\DTO\BusinessExecutionStatus;
use Tetranyble\Approval\Application\Port\Out\Persistence\BusinessExecutionRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

class EloquentBusinessExecutionRepository implements BusinessExecutionRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function project(int $limit, DateTimeImmutable $now): int
    {
        if ($limit < 1 || $limit > 1000) {
            throw new \InvalidArgumentException('Invalid business projection limit');
        }
        $db = $this->db->connection();

        return $db->transaction(function () use ($db, $limit, $now): int {
            // The outbox event is the durable authorization signal, never a client-supplied status.
            $rows = $db->table('approval_outbox as event')
                ->join('approvals as request', function ($join): void {
                    $join->on('request.request_id', '=', 'event.aggregate_id')
                        ->on('request.workspace_id', '=', 'event.workspace_id');
                })
                ->where('event.event_type', 'REQUEST_AUTHORIZED')
                ->where('request.status', 'AUTHORIZED')
                ->whereNotExists(static function (Builder $query): void {
                    $query->selectRaw('1')->from('approval_business_executions as execution')
                        ->whereColumn('execution.outbox_message_id', 'event.id');
                })
                ->select(['event.id as source_event_id', 'event.workspace_id', 'event.aggregate_id', 'event.idempotency_key'])
                ->orderBy('event.id')->limit($limit)->get();
            $count = 0;
            foreach ($rows as $row) {
                $count += $db->table('approval_business_executions')->insertOrIgnore([
                    ...PublicColumns::forWorkspace($row->workspace_id),
                    'request_id' => $row->aggregate_id,
                    'outbox_message_id' => $row->source_event_id,
                    'idempotency_key' => 'approval:business:'.hash('sha256', $row->workspace_id.':'.$row->idempotency_key),
                    'status' => 'PENDING',
                    'attempts' => 0,
                    'available_at' => Utc::toDb($now),
                ]);
            }

            return $count;
        }, attempts: 1);
    }

    public function claim(DateTimeImmutable $now, int $limit, int $leaseSeconds): array
    {
        if ($limit < 1 || $limit > 1000 || $leaseSeconds < 10 || $leaseSeconds > 3600) {
            throw new \InvalidArgumentException('Invalid business execution claim settings');
        }
        $db = $this->db->connection();

        return $db->transaction(function () use ($db, $now, $limit, $leaseSeconds): array {
            $rows = $db->table('approval_business_executions as execution')
                ->join('approvals as request', function ($join): void {
                    $join->on('request.request_id', '=', 'execution.request_id')
                        ->on('request.workspace_id', '=', 'execution.workspace_id');
                })
                ->join('approval_outbox as event', 'event.id', '=', 'execution.outbox_message_id')
                ->whereColumn('event.aggregate_id', 'execution.request_id')
                ->whereColumn('event.workspace_id', 'execution.workspace_id')
                ->where('event.event_type', 'REQUEST_AUTHORIZED')
                ->where('request.status', 'AUTHORIZED')
                ->where('execution.status', 'PENDING')
                ->where('execution.available_at', '<=', Utc::toDb($now))
                ->where(static function (Builder $query) use ($now): void {
                    $query->whereNull('execution.locked_until')->orWhere('execution.locked_until', '<=', Utc::toDb($now));
                })
                ->select([
                    'execution.id', 'execution.workspace_id', 'execution.request_id', 'execution.idempotency_key',
                    'execution.attempts', 'request.workflow_key', 'request.workflow_version_id',
                    'request.subject_type', 'request.subject_id', 'event.occurred_at',
                ])
                ->orderBy('execution.id')->limit($limit)->lockForUpdate()->get();
            $leases = [];
            foreach ($rows as $row) {
                $token = bin2hex(random_bytes(24));
                $attempt = (int) $row->attempts + 1;
                $db->table('approval_business_executions')->where('id', $row->id)->update([
                    'lock_token' => $token,
                    'locked_until' => Utc::toDb($now->add(new DateInterval('PT'.$leaseSeconds.'S'))),
                    'attempts' => $attempt,
                ]);
                $leases[] = new BusinessExecutionLease((int) $row->id, $token, $attempt, new ApprovedBusinessAction(
                    $row->workspace_id,
                    $row->request_id,
                    $row->workflow_key,
                    $row->workflow_version_id,
                    $row->subject_type,
                    $row->subject_id,
                    $row->idempotency_key,
                    Utc::fromDb($row->occurred_at),
                ));
            }

            return $leases;
        }, attempts: 1);
    }

    public function succeed(BusinessExecutionLease $lease, DateTimeImmutable $now): void
    {
        $updated = $this->leased($lease)->update([
            'status' => 'SUCCEEDED', 'succeeded_at' => Utc::toDb($now),
            'locked_until' => null, 'lock_token' => null, 'last_error' => null,
        ]);
        if ($updated !== 1) {
            throw new DomainException('Business execution lease lost before success acknowledgement');
        }
    }

    public function fail(BusinessExecutionLease $lease, string $error, DateTimeImmutable $now, ?DateTimeImmutable $retryAt): void
    {
        $updated = $this->leased($lease)->update([
            'status' => $retryAt === null ? 'DEAD' : 'PENDING',
            'failed_at' => $retryAt === null ? Utc::toDb($now) : null,
            'available_at' => $retryAt === null ? Utc::toDb($now) : Utc::toDb($retryAt),
            'locked_until' => null,
            'lock_token' => null,
            'last_error' => mb_substr($error, 0, 1500),
        ]);
        if ($updated !== 1) {
            throw new DomainException('Business execution lease lost before retry acknowledgement');
        }
    }

    public function status(string $workspaceId, string $requestId): ?BusinessExecutionStatus
    {
        $row = $this->db->connection()->table('approval_business_executions')
            ->where('workspace_id', $workspaceId)->where('request_id', $requestId)->first();

        return $row === null || $row->workspace_id !== $workspaceId || $row->request_id !== $requestId ? null : new BusinessExecutionStatus(
            $row->uuid, $row->status, (int) $row->attempts,
            Utc::fromDb($row->succeeded_at), Utc::fromDb($row->failed_at),
        );
    }

    private function leased(BusinessExecutionLease $lease): Builder
    {
        return $this->db->connection()->table('approval_business_executions')
            ->where('id', $lease->rowId)->where('lock_token', $lease->token)
            ->where('status', 'PENDING');
    }
}
