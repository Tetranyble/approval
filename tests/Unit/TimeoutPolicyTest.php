<?php

namespace Tetranyble\Approval\Tests\Unit;

use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Domain\Routing\StageState;
use Tetranyble\Approval\Domain\Timeout\TimeoutActionType;
use Tetranyble\Approval\Domain\Timeout\TimeoutContext;
use Tetranyble\Approval\Domain\Timeout\TimeoutPlanner;
use Tetranyble\Approval\Domain\Timeout\TimeoutPolicy;
use Tetranyble\Approval\Domain\Timeout\TimeoutSchedule;

class TimeoutPolicyTest extends TestCase
{
    private function policy(): TimeoutPolicy
    {
        return TimeoutPolicy::schedule([
            new TimeoutSchedule(
                'expire_72h',
                TimeoutActionType::EXPIRE,
                72 * 3600
            ),
            new TimeoutSchedule(
                'remind_12h',
                TimeoutActionType::REMIND,
                12 * 3600
            ),
            new TimeoutSchedule(
                'escalate_24h',
                TimeoutActionType::ESCALATE,
                24 * 3600,
                'NOTIFY_SUPERVISOR'
            ),
        ]);
    }

    private function context(
        int $hours,
        array $recorded = [],
        StageState $state = StageState::ACTIVE,
    ): TimeoutContext {
        $activatedAt = new DateTimeImmutable(
            '2026-12-12T00:00:00+00:00'
        );

        return new TimeoutContext(
            'stage-1',
            $state,
            $activatedAt,
            $activatedAt->modify("+{$hours} hours"),
            $recorded
        );
    }

    private function ids(
        TimeoutPolicy $policy,
        TimeoutContext $context
    ): array {
        $plan = (new TimeoutPlanner)->plan(
            $policy,
            $context
        );

        return array_map(
            fn ($action) => $action->actionId,
            $plan->actions
        );
    }

    public function test_disabled_policy(): void
    {
        self::assertSame(
            [],
            $this->ids(
                TimeoutPolicy::disabled(),
                $this->context(80)
            )
        );
    }

    public function test_no_actions_before_deadline(): void
    {
        self::assertSame(
            [],
            $this->ids(
                $this->policy(),
                $this->context(11)
            )
        );
    }

    public function test_reminder_due_at_boundary(): void
    {
        self::assertSame(
            ['remind_12h'],
            $this->ids(
                $this->policy(),
                $this->context(12)
            )
        );
    }

    public function test_multiple_due_actions_are_ordered(): void
    {
        self::assertSame(
            ['remind_12h', 'escalate_24h'],
            $this->ids(
                $this->policy(),
                $this->context(25)
            )
        );
    }

    public function test_recorded_action_is_not_repeated(): void
    {
        self::assertSame(
            ['escalate_24h'],
            $this->ids(
                $this->policy(),
                $this->context(
                    25,
                    ['remind_12h']
                )
            )
        );
    }

    public function test_expiry_suppresses_old_actions(): void
    {
        self::assertSame(
            ['expire_72h'],
            $this->ids(
                $this->policy(),
                $this->context(75)
            )
        );
    }

    public function test_expired_stage_is_not_scheduled(): void
    {
        self::assertSame(
            [],
            $this->ids(
                $this->policy(),
                $this->context(
                    75,
                    [],
                    StageState::EXPIRED
                )
            )
        );
    }

    public function test_idempotency_key_is_stable(): void
    {
        $planner = new TimeoutPlanner;

        $first = $planner->plan(
            $this->policy(),
            $this->context(12)
        )->actions[0];

        $second = $planner->plan(
            $this->policy(),
            $this->context(12)
        )->actions[0];

        self::assertSame(
            'approval-timeout:stage-1:remind_12h',
            $first->idempotencyKey
        );

        self::assertSame(
            $first->idempotencyKey,
            $second->idempotencyKey
        );
    }

    public function test_expiry_must_follow_prior_actions(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        TimeoutPolicy::schedule([
            new TimeoutSchedule(
                'exp',
                TimeoutActionType::EXPIRE,
                60
            ),
            new TimeoutSchedule(
                'rem',
                TimeoutActionType::REMIND,
                120
            ),
        ]);
    }

    public function test_escalation_requires_handler(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new TimeoutSchedule(
            'esc',
            TimeoutActionType::ESCALATE,
            60
        );
    }

    public function test_unknown_recorded_action_fails(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        (new TimeoutPlanner)->plan(
            $this->policy(),
            $this->context(
                25,
                ['unknown']
            )
        );
    }

    public function test_active_stage_cannot_have_expired(): void
    {
        $this->expectException(
            DomainException::class
        );

        (new TimeoutPlanner)->plan(
            $this->policy(),
            $this->context(
                75,
                ['expire_72h']
            )
        );
    }
}
