<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence\Records;

use DateTimeImmutable;
use InvalidArgumentException;
use Tetranyble\Approval\Domain\Timeout\TimeoutActionType;

readonly class TimeoutActionRecord
{
    public function __construct(
        public string $workspaceId,
        public string $requestId,
        public string $stageKey,
        public string $actionId,
        public TimeoutActionType $type,
        public DateTimeImmutable $dueAt,
        public ?string $handlerKey,
    ) {
        foreach ([$workspaceId, $requestId, $stageKey, $actionId] as $id) {
            if (trim($id) === '') {
                throw new InvalidArgumentException('Timeout action identity is required');
            }
        }
        if (($type === TimeoutActionType::ESCALATE) !== ($handlerKey !== null)) {
            throw new InvalidArgumentException('Escalation alone requires a handler key');
        }
    }
}
