<?php

namespace Tetranyble\Approval\Application\DTO;

use DateTimeImmutable;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;

readonly class DelegationGrantRecord
{
    public function __construct(
        public string $uuid,
        public string $workspaceId,
        public string $scopeKey,
        public string $workflowKey,
        public ?string $stageKey,
        public string $principalId,
        public string $delegateId,
        public DelegationMode $source,
        public DateTimeImmutable $validFrom,
        public DateTimeImmutable $validUntil,
        public ?DateTimeImmutable $revokedAt,
    ) {}
}
