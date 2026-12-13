<?php

namespace Tetranyble\Approval\Application\DTO;

use DateTimeImmutable;
use InvalidArgumentException;
use Tetranyble\Approval\Domain\Timeout\TimeoutActionType;

readonly class TimeoutDelivery
{
    public function __construct(
        public string $workspaceId,
        public string $requestId,
        public string $stageKey,
        public string $actionId,
        public TimeoutActionType $type,
        public DateTimeImmutable $dueAt,
        public string $idempotencyKey,
        public ?string $handlerKey = null,
    ) {
        foreach ([$workspaceId, $requestId, $stageKey, $actionId, $idempotencyKey] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Timeout delivery identifiers are required');
            }
        }
        if (! in_array($type, [TimeoutActionType::REMIND, TimeoutActionType::ESCALATE], true)) {
            throw new InvalidArgumentException('Expiry cannot be externally delivered');
        }
        if (($type === TimeoutActionType::ESCALATE) !== ($handlerKey !== null)) {
            throw new InvalidArgumentException('Escalation delivery requires handler key');
        }
    }
}
