<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Business;

use InvalidArgumentException;
use LogicException;
use Tetranyble\Approval\Application\DTO\ApprovedBusinessAction;
use Tetranyble\Approval\Application\Port\Out\ApprovedBusinessActionHandler;

/**
 * Host extension point, not a default executor. The concrete implementation
 * MUST deduplicate $action->idempotencyKey atomically with its business effect,
 * or use an idempotent downstream provider.
 */
abstract class AbstractApprovedBusinessActionHandler implements ApprovedBusinessActionHandler
{
    public function __construct(private readonly string $key)
    {
        if (trim($key) === '') {
            throw new InvalidArgumentException('Business workflow key is required');
        }
    }

    public function workflowKey(): string
    {
        return $this->key;
    }

    public function execute(ApprovedBusinessAction $action): void
    {
        if ($action->workflowKey !== $this->key) {
            throw new LogicException('Business handler received a different workflow');
        }

        $this->executeIdempotently($action);
    }

    abstract protected function executeIdempotently(ApprovedBusinessAction $action): void;
}
