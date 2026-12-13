<?php

namespace Tetranyble\Approval\Application\Services;

use DateInterval;
use InvalidArgumentException;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\Persistence\TimeoutDeliveryOutbox;
use Tetranyble\Approval\Application\Port\Out\TimeoutEscalationHandler;
use Tetranyble\Approval\Application\Port\Out\TimeoutReminderSender;
use Tetranyble\Approval\Domain\Timeout\TimeoutActionType;
use Throwable;

/**
 * Delivers timeout intents outside transactions, with a claim lease and durable retries.
 * Handlers must use the stable idempotency key: a crash after delivery can cause replay.
 */
class ApprovalTimeoutDeliveryWorker
{
    /** @var array<string, TimeoutEscalationHandler> */
    private array $handlers = [];

    /** @param iterable<TimeoutEscalationHandler> $escalationHandlers */
    public function __construct(
        private TimeoutDeliveryOutbox $outbox,
        private ApprovalClock $clock,
        private TimeoutReminderSender $reminders,
        iterable $escalationHandlers = [],
        private int $maxAttempts = 6,
        private int $baseRetrySeconds = 60,
        private int $leaseSeconds = 120,
    ) {
        if ($maxAttempts < 1 || $baseRetrySeconds < 1 || $leaseSeconds < 10) {
            throw new InvalidArgumentException('Invalid timeout delivery retry policy');
        }
        foreach ($escalationHandlers as $handler) {
            if (! $handler instanceof TimeoutEscalationHandler ||
                trim($handler->key()) === '' || isset($this->handlers[$handler->key()])) {
                throw new InvalidArgumentException('Invalid or duplicate escalation handler');
            }
            $this->handlers[$handler->key()] = $handler;
        }
    }

    /** @return array{sent:int, skipped:int, retried:int, dead:int, errors:array<int,string>} */
    public function deliver(int $limit = 50): array
    {
        $report = ['sent' => 0, 'skipped' => 0, 'retried' => 0, 'dead' => 0, 'errors' => []];
        $leases = $this->outbox->claim($this->clock->now(), $limit, $this->leaseSeconds);
        foreach ($leases as $lease) {
            try {
                $d = $lease->delivery;
                // Best-effort freshness check. Cannot exclude a race after the check.
                if (! $this->outbox->stageIsActive($d->workspaceId, $d->requestId, $d->stageKey)) {
                    $this->outbox->finish($lease, $this->clock->now(), 'SKIPPED');
                    $report['skipped']++;

                    continue;
                }
                if ($d->type === TimeoutActionType::REMIND) {
                    $this->reminders->send($d);
                } else {
                    $handler = $this->handlers[$d->handlerKey]
                        ?? throw new InvalidArgumentException('No registered escalation handler for '.$d->handlerKey);
                    $handler->handle($d);
                }
                $this->outbox->finish($lease, $this->clock->now(), 'SENT');
                $report['sent']++;
            } catch (Throwable $e) {
                $retryAt = null;
                if ($lease->attempt < $this->maxAttempts) {
                    $seconds = min(3600, $this->baseRetrySeconds * (2 ** min(10, $lease->attempt - 1)));
                    $retryAt = $this->clock->now()->add(new DateInterval('PT'.$seconds.'S'));
                }
                $this->outbox->fail($lease, $this->clock->now(), $e->getMessage(), $retryAt);
                $retryAt === null ? $report['dead']++ : $report['retried']++;
                $report['errors'][$lease->outboxRowId] = $e->getMessage();
            }
        }

        return $report;
    }
}
