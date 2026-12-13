<?php

namespace Tetranyble\Approval\Domain\Delegation;

use DateTimeImmutable;

class AuthorityEvidence
{
    public function __construct(
        public string $id,
        public DelegationMode $source,
        public string $workspaceId,
        public string $scopeKey,
        public string $workflowKey,
        public ?string $stageKey,
        public string $principalId,
        public string $delegateId,
        public string $authorizedBy,
        public DateTimeImmutable $validFrom,
        public DateTimeImmutable $validUntil,
        public ?DateTimeImmutable $revokedAt = null,
    ) {
        foreach ([
            $id,
            $workspaceId,
            $scopeKey,
            $workflowKey,
            $principalId,
            $delegateId,
            $authorizedBy,
        ] as $value) {
            if (trim($value) === '') {
                throw new \InvalidArgumentException(
                    'Delegation evidence has a blank required field'
                );
            }
        }

        if (
            $stageKey !== null &&
            trim($stageKey) === ''
        ) {
            throw new \InvalidArgumentException(
                'Stage key cannot be blank'
            );
        }

        if (
            $source === DelegationMode::DISABLED ||
            $principalId === $delegateId
        ) {
            throw new \InvalidArgumentException(
                'Invalid delegation evidence source or parties'
            );
        }

        if ($validUntil <= $validFrom) {
            throw new \InvalidArgumentException(
                'Delegation validity window is invalid'
            );
        }
    }

    public function appliesTo(
        DelegationContext $context,
        DelegationMode $mode,
        string $principalId,
        string $actorId,
    ): bool {
        return $this->source === $mode
            && $this->workspaceId === $context->workspaceId
            && $this->scopeKey === $context->scopeKey
            && $this->workflowKey === $context->workflowKey
            && (
                $this->stageKey === null ||
                $this->stageKey === $context->stageKey
            )
            && $this->principalId === $principalId
            && $this->delegateId === $actorId
            && $context->asOf >= $this->validFrom
            && $context->asOf < $this->validUntil
            && (
                $this->revokedAt === null ||
                $context->asOf < $this->revokedAt
            );
    }
}
