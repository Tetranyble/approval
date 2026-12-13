<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Notification;

use InvalidArgumentException;
use LogicException;
use Tetranyble\Approval\Application\DTO\TimeoutDelivery;
use Tetranyble\Approval\Application\Port\Out\TimeoutEscalationHandler;
use Tetranyble\Approval\Domain\Timeout\TimeoutActionType;

/** Host chooses the escalation; this class never reassigns approvers implicitly. */
abstract class AbstractTimeoutEscalationHandler implements TimeoutEscalationHandler
{
    public function __construct(private readonly string $handlerKey)
    {
        if (trim($handlerKey) === '') {
            throw new InvalidArgumentException('Escalation handler key is required');
        }
    }

    public function key(): string
    {
        return $this->handlerKey;
    }

    public function handle(TimeoutDelivery $delivery): void
    {
        if ($delivery->type !== TimeoutActionType::ESCALATE || $delivery->handlerKey !== $this->handlerKey) {
            throw new LogicException('Escalation handler received another action');
        }

        $this->escalateIdempotently($delivery);
    }

    abstract protected function escalateIdempotently(TimeoutDelivery $delivery): void;
}
