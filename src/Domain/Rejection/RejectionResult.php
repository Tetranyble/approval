<?php

namespace Tetranyble\Approval\Domain\Rejection;

class RejectionResult
{
    /**
     * @param  list<string>  $reasonCodes
     */
    private function __construct(
        public RejectionDisposition $disposition,
        public array $reasonCodes,
    ) {
        if (
            ($disposition === RejectionDisposition::NO_BLOCK)
            !== ($reasonCodes === [])
        ) {
            throw new \InvalidArgumentException(
                'Inconsistent rejection result'
            );
        }

        foreach ($reasonCodes as $reason) {
            if (
                ! is_string($reason) ||
                trim($reason) === ''
            ) {
                throw new \InvalidArgumentException(
                    'Invalid rejection reason'
                );
            }
        }
    }

    public static function noBlock(): self
    {
        return new self(
            RejectionDisposition::NO_BLOCK,
            []
        );
    }

    public static function hold(string $reason): self
    {
        return new self(
            RejectionDisposition::HOLD,
            [$reason]
        );
    }

    public static function reject(string $reason): self
    {
        return new self(
            RejectionDisposition::REJECT,
            [$reason]
        );
    }

    /** @param list<string> $reasons */
    public static function combined(
        RejectionDisposition $disposition,
        array $reasons,
    ): self {
        return new self($disposition, $reasons);
    }
}
