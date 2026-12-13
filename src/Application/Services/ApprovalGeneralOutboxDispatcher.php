<?php

namespace Tetranyble\Approval\Application\Services;

use DateInterval;
use InvalidArgumentException;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\ApprovalEventPublisher;
use Tetranyble\Approval\Application\Port\Out\Persistence\GeneralOutboxDeliveryRepository;
use Throwable;

/**
 * At-least-once transport relay. Never performs external I/O under a DB lock.
 * REQUEST_AUTHORIZED may also be projected by the independent business worker.
 */
class ApprovalGeneralOutboxDispatcher
{
    public function __construct(
        private GeneralOutboxDeliveryRepository $outbox,
        private ApprovalClock $clock,
        private ApprovalEventPublisher $publisher,
        private int $maxAttempts = 8,
        private int $baseRetrySeconds = 60,
        private int $leaseSeconds = 120,
    ) {
        if ($maxAttempts < 1 || $maxAttempts > 100 || $baseRetrySeconds < 1 ||
            $baseRetrySeconds > 3600 || $leaseSeconds < 10 || $leaseSeconds > 3600) {
            throw new InvalidArgumentException('Invalid general outbox delivery settings');
        }
    }

    /** @return array{published:int,retried:int,dead:int,errors:array<int,string>} */
    public function dispatch(int $limit = 50): array
    {
        if ($limit < 1 || $limit > 1000) {
            throw new InvalidArgumentException('Invalid outbox dispatch batch limit');
        }
        $report = ['published' => 0, 'retried' => 0, 'dead' => 0, 'errors' => []];
        $leases = $this->outbox->claim($this->clock->now(), $limit, $this->leaseSeconds);
        foreach ($leases as $lease) {
            try {
                // Conversion is inside the catch: malformed rows become dead letters
                // without poisoning all other messages in the batch.
                $event = $lease->toEvent();
                $this->publisher->publish($event);
                $this->outbox->acknowledge($lease, $this->clock->now());
                $report['published']++;
            } catch (Throwable $exception) {
                $at = $this->clock->now();
                $retryAt = null;
                if ($lease->attempt < $this->maxAttempts) {
                    $delay = min(3600, $this->baseRetrySeconds * (2 ** min(10, $lease->attempt - 1)));
                    $retryAt = $at->add(new DateInterval('PT'.$delay.'S'));
                }
                // Database failures during failure-recording must surface to the operator.
                $this->outbox->fail($lease, $at, $exception->getMessage(), $retryAt);
                $retryAt === null ? $report['dead']++ : $report['retried']++;
                $report['errors'][$lease->outboxRowId] = $exception->getMessage();
            }
        }

        return $report;
    }
}
