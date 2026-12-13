<?php

namespace Tetranyble\Approval\Domain\Timeout;

class TimeoutSchedule
{
    public function __construct(
        public string $id,
        public TimeoutActionType $type,
        public int $afterSeconds,
        public ?string $handlerKey = null,
    ) {
        if (! preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $id)) {
            throw new \InvalidArgumentException(
                'Invalid timeout action ID'
            );
        }

        if (
            $afterSeconds < 1 ||
            $afterSeconds > 365 * 24 * 3600
        ) {
            throw new \InvalidArgumentException(
                'Timeout must be between 1 second and 365 days'
            );
        }

        if ($type === TimeoutActionType::ESCALATE) {
            if (
                $handlerKey === null ||
                ! preg_match(
                    '/^[A-Z][A-Z0-9_]{0,79}$/D',
                    $handlerKey
                )
            ) {
                throw new \InvalidArgumentException(
                    'Escalation requires a registered handler key'
                );
            }
        } elseif ($handlerKey !== null) {
            throw new \InvalidArgumentException(
                'Only escalation actions accept a handler key'
            );
        }
    }
}
