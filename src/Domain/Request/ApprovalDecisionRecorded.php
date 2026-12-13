<?php

namespace Tetranyble\Approval\Domain\Request;

use DateTimeImmutable;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;

class ApprovalDecisionRecorded implements ApprovalEvent
{
    public string $type;

    public function __construct(
        public string $requestId,
        public string $decisionId,
        public string $stageKey,
        public string $principalId,
        public string $actorId,
        public Vote $vote,
        public DateTimeImmutable $occurredAt,
        public ?string $delegationEvidenceId,
        public ?DelegationMode $delegationMode,
        public ?string $reasonCode,
        public ?string $retainedFromDecisionId = null,
        public ?DateTimeImmutable $originalDecidedAt = null,
        public bool $automatic = false,
    ) {
        $this->type = 'DECISION_RECORDED';
    }

    public static function fromDecision(
        string $requestId,
        ApprovalDecision $decision
    ): self {
        return new self(
            $requestId,
            $decision->id,
            $decision->stageKey,
            $decision->principalId,
            $decision->actorId,
            $decision->vote,
            $decision->decidedAt,
            $decision->delegationEvidenceId,
            $decision->delegationMode,
            $decision->reasonCode,
            $decision->retainedFromDecisionId,
            $decision->originalDecidedAt,
            $decision->automatic,
        );
    }
}
