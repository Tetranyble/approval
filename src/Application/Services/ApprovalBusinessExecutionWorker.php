<?php

namespace Tetranyble\Approval\Application\Services;

use DateInterval;
use InvalidArgumentException;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\ApprovedBusinessActionHandler;
use Tetranyble\Approval\Application\Port\Out\Persistence\BusinessExecutionRepository;
use Throwable;

/** At-least-once business execution, with a separate lifecycle from approval authorization. */
class ApprovalBusinessExecutionWorker
{
    /** @var array<string, ApprovedBusinessActionHandler> */
    private array $handlers = [];

    /** @param iterable<ApprovedBusinessActionHandler> $handlers */
    public function __construct(
        private BusinessExecutionRepository $repository,
        private ApprovalClock $clock,
        iterable $handlers = [],
        private int $maxAttempts = 8,
        private int $baseRetrySeconds = 60,
        private int $leaseSeconds = 120,
    ) {
        if ($maxAttempts < 1 || $baseRetrySeconds < 1 || $leaseSeconds < 10) {
            throw new InvalidArgumentException('Invalid business execution worker retry settings');
        }
        foreach ($handlers as $handler) {
            if (! $handler instanceof ApprovedBusinessActionHandler || trim($handler->workflowKey()) === '' || isset($this->handlers[$handler->workflowKey()])) {
                throw new InvalidArgumentException('Invalid or duplicate business action handler');
            }
            $this->handlers[$handler->workflowKey()] = $handler;
        }
    }

    /** @return array{projected:int,succeeded:int,retried:int,dead:int,errors:list<string>} */
    public function process(int $limit = 50): array
    {
        if ($limit < 1 || $limit > 1000) {
            throw new InvalidArgumentException('Invalid business execution batch limit');
        }
        $report = ['projected' => $this->repository->project($limit, $this->clock->now()), 'succeeded' => 0, 'retried' => 0, 'dead' => 0, 'errors' => []];
        foreach ($this->repository->claim($this->clock->now(), $limit, $this->leaseSeconds) as $lease) {
            try {
                $action = $lease->action;
                $handler = $this->handlers[$action->workflowKey]
                    ?? throw new InvalidArgumentException('No registered business executor for '.$action->workflowKey);
                $handler->execute($action);
                $this->repository->succeed($lease, $this->clock->now());
                $report['succeeded']++;
            } catch (Throwable $exception) {
                $retryAt = null;
                if ($lease->attempt < $this->maxAttempts) {
                    $delay = min(3600, $this->baseRetrySeconds * (2 ** min(10, $lease->attempt - 1)));
                    $retryAt = $this->clock->now()->add(new DateInterval('PT'.$delay.'S'));
                }
                $this->repository->fail($lease, $exception->getMessage(), $this->clock->now(), $retryAt);
                $retryAt === null ? $report['dead']++ : $report['retried']++;
                $report['errors'][] = $exception->getMessage();
            }
        }

        return $report;
    }
}
