<?php

namespace Tetranyble\Approval\Domain\Request;

use DomainException;
use Tetranyble\Approval\Domain\Routing\StageState;

class ApprovalStateMachine
{
    public function assertStageTransition(
        StageState $from,
        StageState $to
    ): void {
        $allowed = match ($from) {
            StageState::WAITING => [
                StageState::ACTIVE,
                StageState::SKIPPED,
                StageState::BLOCKED,
            ],

            StageState::ACTIVE => [
                StageState::APPROVED,
                StageState::REJECTED,
                StageState::EXPIRED,
            ],

            default => [],
        };

        if (! in_array($to, $allowed, true)) {
            throw new DomainException(
                'Illegal stage transition: '
                ."{$from->value} -> {$to->value}"
            );
        }
    }

    public function assertRequestTransition(
        ApprovalRequestStatus $from,
        ApprovalRequestStatus $to
    ): void {
        if (
            $from !== ApprovalRequestStatus::IN_PROGRESS ||
            $to === ApprovalRequestStatus::IN_PROGRESS
        ) {
            throw new DomainException(
                'Illegal request transition: '
                ."{$from->value} -> {$to->value}"
            );
        }
    }
}
