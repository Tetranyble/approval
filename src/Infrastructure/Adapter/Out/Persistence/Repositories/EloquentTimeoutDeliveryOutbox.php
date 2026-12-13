<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DateInterval;
use DateTimeImmutable;
use DomainException;
use Tetranyble\Approval\Application\DTO\TimeoutDelivery;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\TimeoutOutboxLease;
use Tetranyble\Approval\Application\Port\Out\Persistence\TimeoutDeliveryOutbox;
use Tetranyble\Approval\Domain\Timeout\TimeoutActionType;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

/** At-least-once leased relay. A crashed worker releases its claim when locked_until passes. */
class EloquentTimeoutDeliveryOutbox implements TimeoutDeliveryOutbox
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function claim(DateTimeImmutable $now, int $limit, int $leaseSeconds): array
    {
        if ($limit < 1 || $limit > 1000 || $leaseSeconds < 10 || $leaseSeconds > 3600) {
            throw new \InvalidArgumentException('Invalid delivery batch size or lease duration');
        }
        $db = $this->db->connection();

        // A short DB transaction claims work; no external I/O inside it.
        return $db->transaction(function () use ($db, $now, $limit, $leaseSeconds): array {
            $rows = $db->table('approval_outbox')
                ->whereIn('event_type', ['APPROVAL_TIMEOUT_REMIND', 'APPROVAL_TIMEOUT_ESCALATE'])
                ->whereNull('published_at')->whereNull('failed_at')
                ->where(static fn ($q) => $q->whereNull('available_at')
                    ->orWhere('available_at', '<=', Utc::toDb($now)))
                ->where(static fn ($q) => $q->whereNull('locked_until')
                    ->orWhere('locked_until', '<=', Utc::toDb($now)))
                ->orderBy('id')->limit($limit)->lockForUpdate()->get();
            $leases = [];
            foreach ($rows as $row) {
                $payload = json_decode((string) $row->payload, true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($payload)) {
                    throw new DomainException('Malformed timeout outbox payload');
                }
                $type = TimeoutActionType::from((string) ($payload['type'] ?? ''));
                if ($row->event_type !== 'APPROVAL_TIMEOUT_'.$type->value ||
                    $payload['workspace_id'] !== $row->workspace_id ||
                    $payload['request_id'] !== $row->aggregate_id ||
                    $payload['idempotency_key'] !== $row->idempotency_key) {
                    throw new DomainException('Timeout outbox payload identity mismatch');
                }
                $delivery = new TimeoutDelivery(
                    (string) $payload['workspace_id'], (string) $payload['request_id'],
                    (string) $payload['stage_key'], (string) $payload['action_id'],
                    $type, new DateTimeImmutable((string) $payload['due_at']),
                    (string) $payload['idempotency_key'], $payload['handler_key'] ?? null,
                );
                $token = bin2hex(random_bytes(24));
                $db->table('approval_outbox')->where('id', $row->id)->update([
                    'lock_token' => $token,
                    'locked_until' => Utc::toDb($now->add(new DateInterval('PT'.$leaseSeconds.'S'))),
                    'attempts' => (int) $row->attempts + 1,
                ]);
                $leases[] = new TimeoutOutboxLease((int) $row->id, $token, (int) $row->attempts + 1, $delivery);
            }

            return $leases;
        }, attempts: 1);
    }

    public function finish(TimeoutOutboxLease $lease, DateTimeImmutable $at, string $outcome): void
    {
        if (! in_array($outcome, ['SENT', 'SKIPPED'], true)) {
            throw new \InvalidArgumentException('Invalid outbox outcome');
        }
        $n = $this->db->connection()->table('approval_outbox')->where('id', $lease->outboxRowId)
            ->where('lock_token', $lease->leaseToken)->whereNull('published_at')->whereNull('failed_at')
            ->update(['published_at' => Utc::toDb($at), 'delivery_outcome' => $outcome,
                'locked_until' => null, 'lock_token' => null, 'last_error' => null]);
        if ($n !== 1) {
            throw new DomainException('Timeout delivery lease lost before acknowledgement');
        }
    }

    public function fail(TimeoutOutboxLease $lease, DateTimeImmutable $now, string $error, ?DateTimeImmutable $retryAt): void
    {
        $n = $this->db->connection()->table('approval_outbox')->where('id', $lease->outboxRowId)
            ->where('lock_token', $lease->leaseToken)->whereNull('published_at')->whereNull('failed_at')
            ->update(['locked_until' => null, 'lock_token' => null,
                'available_at' => $retryAt === null ? null : Utc::toDb($retryAt),
                'failed_at' => $retryAt === null ? Utc::toDb($now) : null,
                'last_error' => substr($error, 0, 1500)]);
        if ($n !== 1) {
            throw new DomainException('Timeout delivery lease lost before failure recording');
        }
    }

    public function stageIsActive(string $workspaceId, string $requestId, string $stageKey): bool
    {
        return $this->db->connection()->table('approval_stages as s')
            ->join('approvals as a', 'a.id', '=', 's.approval_id')
            ->where('a.workspace_id', $workspaceId)->where('a.request_id', $requestId)
            ->where('a.status', 'IN_PROGRESS')->where('s.stage_key', $stageKey)
            ->where('s.status', 'ACTIVE')->exists();
    }
}
