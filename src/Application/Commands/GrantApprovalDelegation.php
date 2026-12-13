<?php

namespace Tetranyble\Approval\Application\Commands;

use DateTimeImmutable;
use InvalidArgumentException;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;

readonly class GrantApprovalDelegation
{
    public function __construct(
        public string $workspaceId,
        public string $actorId,
        public string $scopeKey,
        public string $workflowKey,
        public ?string $stageKey,
        public string $principalId,
        public string $delegateId,
        public DelegationMode $source,
        public DateTimeImmutable $validFrom,
        public DateTimeImmutable $validUntil,
        public string $commandKey,
        public string $reasonCode,
    ) {
        foreach ([$workspaceId, $actorId, $scopeKey, $workflowKey, $principalId, $delegateId, $commandKey] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Delegation command has a blank required value');
            }
        }
        if ($principalId === $delegateId || $source === DelegationMode::DISABLED || $validUntil <= $validFrom) {
            throw new InvalidArgumentException('Invalid delegated authority');
        }
        if ($stageKey !== null && trim($stageKey) === '') {
            throw new InvalidArgumentException('Invalid stage key');
        }
        if (! preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $reasonCode)) {
            throw new InvalidArgumentException('Delegation requires a reason code');
        }
        if (strlen($commandKey) > 128) {
            throw new InvalidArgumentException('Command key is too long');
        }
    }
}
