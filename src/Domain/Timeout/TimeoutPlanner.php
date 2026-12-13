<?php

namespace Tetranyble\Approval\Domain\Timeout;

use DateInterval;
use DateTimeImmutable;
use DomainException;
use Tetranyble\Approval\Domain\Routing\StageState;

class TimeoutPlanner
{
    public function plan(
        TimeoutPolicy $policy,
        TimeoutContext $context
    ): TimeoutPlan {
        $actions = $policy->actions();

        $known = [];
        $expiry = null;

        foreach ($actions as $action) {
            $known[$action->id] = true;

            if ($action->type === TimeoutActionType::EXPIRE) {
                $expiry = $action;
            }
        }

        // A running instance must reference only actions
        // from its frozen timeout configuration.
        foreach ($context->recordedActionIds as $id) {
            if (! isset($known[$id])) {
                throw new \InvalidArgumentException(
                    'Recorded action not present '
                    .'in frozen timeout policy'
                );
            }

            if (
                $context->stageState === StageState::ACTIVE &&
                $expiry?->id === $id
            ) {
                throw new DomainException(
                    'Active stage cannot have recorded expiry'
                );
            }
        }

        // Timers do not act on inactive or terminal stages.
        if ($context->stageState !== StageState::ACTIVE) {
            return new TimeoutPlan([]);
        }

        // Terminal expiration wins over overdue
        // reminders and escalations.
        if (
            $expiry !== null &&
            $context->asOf >= $this->dueAt(
                $expiry,
                $context->activatedAt
            )
        ) {
            return new TimeoutPlan([
                $this->intent($expiry, $context),
            ]);
        }

        $recorded = array_fill_keys(
            $context->recordedActionIds,
            true
        );

        $due = [];

        foreach ($actions as $action) {
            if (isset($recorded[$action->id])) {
                continue;
            }

            if (
                $context->asOf >= $this->dueAt(
                    $action,
                    $context->activatedAt
                )
            ) {
                $due[] = $this->intent(
                    $action,
                    $context
                );
            }
        }

        return new TimeoutPlan($due);
    }

    private function dueAt(
        TimeoutSchedule $action,
        DateTimeImmutable $activatedAt
    ): DateTimeImmutable {
        return $activatedAt->add(
            new DateInterval(
                'PT'.$action->afterSeconds.'S'
            )
        );
    }

    private function intent(
        TimeoutSchedule $action,
        TimeoutContext $context
    ): TimeoutActionIntent {
        return new TimeoutActionIntent(
            stageInstanceId: $context->stageInstanceId,
            actionId: $action->id,
            type: $action->type,
            dueAt: $this->dueAt(
                $action,
                $context->activatedAt
            ),
            idempotencyKey: 'approval-timeout:'
            .$context->stageInstanceId
            .':'
            .$action->id,
            handlerKey: $action->handlerKey,
        );
    }
}
