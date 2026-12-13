<?php

namespace Tetranyble\Approval\Domain\Request;

use DateTimeImmutable;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;

class ApprovalDecision
{
    public function __construct(
        public string $id,
        public string $stageKey,
        public string $principalId,
        public string $actorId,
        public Vote $vote,
        public DateTimeImmutable $decidedAt,
        public ?string $delegationEvidenceId = null,
        public ?DelegationMode $delegationMode = null,
        public ?string $reasonCode = null,
        public ?string $retainedFromDecisionId = null,
        public ?DateTimeImmutable $originalDecidedAt = null,
        public bool $automatic = false,
    ) {
        foreach (
            [$id, $stageKey, $principalId, $actorId] as $value
        ) {
            if (trim($value) === '') {
                throw new \InvalidArgumentException(
                    'Decision identifiers cannot be empty'
                );
            }
        }

        if (
            $reasonCode !== null &&
            ! preg_match(
                '/^[A-Z][A-Z0-9_]{0,79}$/D',
                $reasonCode
            )
        ) {
            throw new \InvalidArgumentException(
                'Invalid decision reason code'
            );
        }

        $isDelegated = $principalId !== $actorId;
        if (($retainedFromDecisionId === null) !== ($originalDecidedAt === null) ||
            ($retainedFromDecisionId !== null && (trim($retainedFromDecisionId) === '' ||
                $retainedFromDecisionId === $id || $originalDecidedAt > $decidedAt)) ||
            (($automatic || $retainedFromDecisionId !== null) && ($isDelegated || $vote !== Vote::APPROVE))) {
            throw new \InvalidArgumentException('Invalid signature provenance');
        }

        if (
            ! $isDelegated &&
            (
                $delegationEvidenceId !== null ||
                $delegationMode !== null
            )
        ) {
            throw new \InvalidArgumentException(
                'Direct vote cannot carry delegation evidence'
            );
        }

        if (
            $isDelegated &&
            (
                $delegationEvidenceId === null ||
                trim($delegationEvidenceId) === '' ||
                $delegationMode === null ||
                $delegationMode === DelegationMode::DISABLED
            )
        ) {
            throw new \InvalidArgumentException(
                'Delegated vote requires valid authority evidence'
            );
        }
    }

    public function isDelegated(): bool
    {
        return $this->principalId !== $this->actorId;
    }

    /**
     * Compares command identity and intent,
     * excluding the server-generated timestamp.
     */
    public function sameCommandAs(self $other): bool
    {
        return $this->id === $other->id
            && $this->stageKey === $other->stageKey
            && $this->principalId === $other->principalId
            && $this->actorId === $other->actorId
            && $this->vote === $other->vote
            && $this->delegationEvidenceId ===
            $other->delegationEvidenceId
            && $this->delegationMode ===
            $other->delegationMode
            && $this->reasonCode === $other->reasonCode
            && $this->retainedFromDecisionId === $other->retainedFromDecisionId
            && $this->originalDecidedAt == $other->originalDecidedAt
            && $this->automatic === $other->automatic;
    }
}
