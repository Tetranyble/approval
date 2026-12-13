<?php

namespace Tetranyble\Approval\Application\DTO;

use DateTimeImmutable;

readonly class BusinessExecutionStatus
{
    public function __construct(
        public string $uuid,
        public string $state,
        public int $attempts,
        public ?DateTimeImmutable $succeededAt,
        public ?DateTimeImmutable $failedAt,
    ) {}
}
