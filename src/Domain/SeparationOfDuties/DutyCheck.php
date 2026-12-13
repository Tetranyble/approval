<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties;

class DutyCheck
{
    private function __construct(
        public DutyStatus $status,
        public ?string $reason,
    ) {}

    public static function satisfied(): self
    {
        return new self(DutyStatus::SATISFIED, null);
    }

    public static function pending(string $reason): self
    {
        return new self(DutyStatus::PENDING, $reason);
    }

    public static function violated(string $reason): self
    {
        return new self(DutyStatus::VIOLATED, $reason);
    }
}
