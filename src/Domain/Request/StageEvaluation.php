<?php

namespace Tetranyble\Approval\Domain\Request;

use DomainException;
use Tetranyble\Approval\Domain\Authorization\AuthorizationMode;
use Tetranyble\Approval\Domain\Authorization\AuthorizationOutcome;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;
use Tetranyble\Approval\Domain\Rejection\RejectionDisposition;
use Tetranyble\Approval\Domain\Routing\StageState;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyStatus;

class StageEvaluation
{
    public function __construct(
        public AuthorizationMode $mode,
        public ?DecisionStatus $humanDecision,
        public RejectionDisposition $rejection,
        public AuthorizationOutcome $authorization,
        public DutyStatus $separationOfDuties,
    ) {
        if (
            $mode === AuthorizationMode::RULE_BASED &&
            $humanDecision !== null
        ) {
            throw new \InvalidArgumentException(
                'Rule-based stage must not carry a human quorum'
            );
        }

        if (
            $mode !== AuthorizationMode::RULE_BASED &&
            $humanDecision === null
        ) {
            throw new \InvalidArgumentException(
                'Human decision evaluation is required'
            );
        }
    }

    /**
     * Null means the stage remains ACTIVE.
     */
    public function terminalStageState(): ?StageState
    {
        if (
            $this->separationOfDuties === DutyStatus::VIOLATED ||
            $this->authorization ===
            AuthorizationOutcome::POLICY_VIOLATION
        ) {
            throw new DomainException(
                'Governance violation; do not finalize the stage'
            );
        }

        if (
            $this->rejection === RejectionDisposition::REJECT ||
            $this->humanDecision === DecisionStatus::IMPOSSIBLE ||
            $this->authorization === AuthorizationOutcome::DENIED
        ) {
            return StageState::REJECTED;
        }

        if (
            $this->rejection === RejectionDisposition::NO_BLOCK &&
            $this->authorization === AuthorizationOutcome::SATISFIED &&
            $this->separationOfDuties === DutyStatus::SATISFIED &&
            (
                $this->mode === AuthorizationMode::RULE_BASED ||
                $this->humanDecision === DecisionStatus::SATISFIED
            )
        ) {
            return StageState::APPROVED;
        }

        return null;
    }
}
