<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DateInterval;
use DateTimeImmutable;
use DomainException;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;
use Tetranyble\Approval\Application\Identity\PublicUuid;
use Tetranyble\Approval\Application\Port\Out\Persistence\GeneralOutboxDeliveryRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\GeneralOutboxLease;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

/** Shares the existing approval_outbox lease columns with the timeout worker. */
class EloquentGeneralOutboxDeliveryRepository implements GeneralOutboxDeliveryRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function claim(DateTimeImmutable $now, int $limit, int $leaseSeconds): array
    {
        if ($limit < 1 || $limit > 1000 || $leaseSeconds < 10 || $leaseSeconds > 3600) {
            throw new InvalidArgumentException('Invalid general outbox claim parameters');
        }
        $db = $this->db->connection();

        return $db->transaction(function () use ($db, $now, $limit, $leaseSeconds): array {
            $rows = $this->general($db->table('approval_outbox'))
                ->whereNull('published_at')
                ->whereNull('failed_at')
                // Strict per-request ordering: do not publish event N+1 while an
                // earlier event remains unacknowledged, leased, or dead-lettered.
                // Timeout notifications have an independent delivery lifecycle.
                ->whereNotExists(static function (Builder $earlier): void {
                    $earlier->selectRaw('1')->from('approval_outbox as previous')
                        ->whereColumn('previous.workspace_id', 'approval_outbox.workspace_id')
                        ->whereColumn('previous.aggregate_id', 'approval_outbox.aggregate_id')
                        ->whereColumn('previous.id', '<', 'approval_outbox.id')
                        ->where('previous.event_type', 'not like', 'APPROVAL_TIMEOUT%')
                        ->whereNull('previous.published_at');
                })
                ->where(static fn (Builder $q) => $q->whereNull('available_at')
                    ->orWhere('available_at', '<=', Utc::toDb($now)))
                ->where(static fn (Builder $q) => $q->whereNull('locked_until')
                    ->orWhere('locked_until', '<=', Utc::toDb($now)))
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->get();

            $leases = [];
            foreach ($rows as $row) {
                $token = bin2hex(random_bytes(24));
                $attempt = (int) $row->attempts + 1;
                $db->table('approval_outbox')->where('id', $row->id)->update([
                    'lock_token' => $token,
                    'locked_until' => Utc::toDb($now->add(new DateInterval('PT'.$leaseSeconds.'S'))),
                    'attempts' => $attempt,
                ]);
                $leases[] = new GeneralOutboxLease(
                    (int) $row->id,
                    $token,
                    $attempt,
                    (string) $row->uuid,
                    (string) $row->workspace_id,
                    (string) $row->aggregate_id,
                    (string) $row->event_type,
                    (string) $row->idempotency_key,
                    (string) $row->payload,
                    Utc::fromDb((string) $row->occurred_at),
                );
            }

            return $leases;
        }, attempts: 1);
    }

    public function acknowledge(GeneralOutboxLease $lease, DateTimeImmutable $at): void
    {
        $affected = $this->owned($lease)->update([
            'published_at' => Utc::toDb($at),
            'delivery_outcome' => 'SENT',
            'lock_token' => null,
            'locked_until' => null,
            'available_at' => null,
            'last_error' => null,
        ]);
        if ($affected !== 1) {
            throw new DomainException('General outbox delivery lease lost before acknowledgement');
        }
    }

    public function fail(
        GeneralOutboxLease $lease,
        DateTimeImmutable $at,
        string $reason,
        ?DateTimeImmutable $retryAt,
    ): void {
        $affected = $this->owned($lease)->update([
            'lock_token' => null,
            'locked_until' => null,
            'available_at' => $retryAt === null ? null : Utc::toDb($retryAt),
            'failed_at' => $retryAt === null ? Utc::toDb($at) : null,
            'last_error' => substr($reason, 0, 1500),
        ]);
        if ($affected !== 1) {
            throw new DomainException('General outbox delivery lease lost before failure recording');
        }
    }

    public function redrive(
        string $workspaceId,
        string $eventUuid,
        string $operatorId,
        string $reason,
        DateTimeImmutable $at,
    ): bool {
        PublicUuid::validate($eventUuid);
        if (trim($workspaceId) === '' || strlen($workspaceId) > 191 ||
            trim($operatorId) === '' || strlen($operatorId) > 191 ||
            trim($reason) === '' || strlen($reason) > 1000) {
            throw new InvalidArgumentException('A workspace, operator and redrive reason are required');
        }
        $db = $this->db->connection();

        return $db->transaction(function () use ($db, $workspaceId, $eventUuid, $operatorId, $reason, $at): bool {
            $row = $this->general($db->table('approval_outbox'))
                ->where('workspace_id', $workspaceId)
                ->where('uuid', $eventUuid)
                ->lockForUpdate()->first();
            if ($row === null || $row->workspace_id !== $workspaceId || $row->uuid !== $eventUuid ||
                $row->published_at !== null || $row->failed_at === null) {
                return false;
            }
            $db->table('approval_outbox_redrives')->insert([
                ...PublicColumns::forWorkspace($workspaceId),
                'outbox_id' => (int) $row->id,
                'operator_id' => $operatorId,
                'reason' => $reason,
                'previous_attempts' => (int) $row->attempts,
                'created_at' => Utc::toDb($at),
            ]);
            $updated = $db->table('approval_outbox')->where('id', $row->id)
                ->where('workspace_id', $workspaceId)
                ->whereNotNull('failed_at')
                ->whereNull('published_at')
                ->update([
                    'attempts' => 0,
                    'failed_at' => null,
                    'available_at' => Utc::toDb($at),
                    'locked_until' => null,
                    'lock_token' => null,
                    'last_error' => null,
                ]);
            if ($updated !== 1) {
                throw new DomainException('Outbox redrive raced with another operator');
            }

            return true;
        }, attempts: 1);
    }

    public function stats(DateTimeImmutable $now, ?string $workspaceId = null): array
    {
        if ($workspaceId !== null && (trim($workspaceId) === '' || strlen($workspaceId) > 191)) {
            throw new InvalidArgumentException('Invalid workspace scope');
        }
        $db = $this->db->connection();
        $scope = function () use ($db, $workspaceId): Builder {
            $query = $this->general($db->table('approval_outbox'));
            if ($workspaceId !== null) {
                $query->where('workspace_id', $workspaceId);
            }

            return $query;
        };
        $nowDb = Utc::toDb($now);

        return [
            'pending' => $scope()->whereNull('published_at')->whereNull('failed_at')
                ->where(static fn (Builder $q) => $q->whereNull('locked_until')->orWhere('locked_until', '<=', $nowDb))
                ->where(static fn (Builder $q) => $q->whereNull('available_at')->orWhere('available_at', '<=', $nowDb))
                ->count(),
            'in_flight' => $scope()->whereNull('published_at')->whereNull('failed_at')
                ->where('locked_until', '>', $nowDb)->count(),
            'delayed' => $scope()->whereNull('published_at')->whereNull('failed_at')
                ->where('available_at', '>', $nowDb)
                ->where(static fn (Builder $q) => $q->whereNull('locked_until')->orWhere('locked_until', '<=', $nowDb))
                ->count(),
            'dead' => $scope()->whereNull('published_at')->whereNotNull('failed_at')->count(),
            'published' => $scope()->whereNotNull('published_at')->count(),
        ];
    }

    private function general(Builder $query): Builder
    {
        // Prefix exclusion reserves ALL timeout notifications for their own worker.
        return $query->where('event_type', 'not like', 'APPROVAL_TIMEOUT%');
    }

    private function owned(GeneralOutboxLease $lease): Builder
    {
        return $this->general($this->db->connection()->table('approval_outbox'))
            ->where('id', $lease->outboxRowId)
            ->where('uuid', $lease->uuid)
            ->where('workspace_id', $lease->workspaceId)
            ->where('lock_token', $lease->leaseToken)
            ->whereNull('published_at')
            ->whereNull('failed_at');
    }
}
