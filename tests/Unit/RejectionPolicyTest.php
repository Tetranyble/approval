<?php

namespace Tetranyble\Approval\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Domain\Decision\DecisionContext;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Rejection\Policies\FraudFlagPolicy;
use Tetranyble\Approval\Domain\Rejection\RejectionContext;
use Tetranyble\Approval\Domain\Rejection\RejectionDisposition;
use Tetranyble\Approval\Domain\Rejection\RejectionEngine;
use Tetranyble\Approval\Domain\Rejection\RejectionPolicyConfig;
use Tetranyble\Approval\Domain\Rejection\VetoReview;

class RejectionPolicyTest extends TestCase
{
    private function context(
        array $votes,
        DecisionStatus $status,
        array $veto = [],
        array $facts = [],
    ): RejectionContext {
        return new RejectionContext(
            new DecisionContext(
                array_fill_keys(
                    ['A', 'B', 'C', 'D', 'E'],
                    1
                ),
                $votes,
            ),
            $status,
            $veto,
            $facts,
        );
    }

    public function test_any_reject_blocks(): void
    {
        $result = (new RejectionEngine)->evaluate(
            [RejectionPolicyConfig::anyReject()],
            $this->context(
                [
                    'A' => Vote::APPROVE,
                    'B' => Vote::REJECT,
                ],
                DecisionStatus::PENDING
            )
        );

        self::assertSame(
            RejectionDisposition::REJECT,
            $result->disposition
        );
    }

    public function test_one_rejection_can_leave_quorum_possible(): void
    {
        $result = (new RejectionEngine)->evaluate(
            [RejectionPolicyConfig::quorumImpossible()],
            $this->context(
                [
                    'A' => Vote::APPROVE,
                    'B' => Vote::REJECT,
                ],
                DecisionStatus::PENDING
            )
        );

        self::assertSame(
            RejectionDisposition::NO_BLOCK,
            $result->disposition
        );
    }

    public function test_impossible_requirement_is_terminal(): void
    {
        $result = (new RejectionEngine)->evaluate(
            [RejectionPolicyConfig::anyReject()],
            $this->context(
                [
                    'A' => Vote::ABSTAIN,
                    'B' => Vote::ABSTAIN,
                    'C' => Vote::ABSTAIN,
                ],
                DecisionStatus::IMPOSSIBLE
            )
        );

        self::assertSame(
            RejectionDisposition::REJECT,
            $result->disposition
        );
    }

    public function test_veto_clearance_is_required(): void
    {
        $result = (new RejectionEngine)->evaluate(
            [
                RejectionPolicyConfig::veto([
                    'risk',
                    'compliance',
                ]),
            ],
            $this->context(
                [
                    'A' => Vote::APPROVE,
                    'B' => Vote::APPROVE,
                    'C' => Vote::APPROVE,
                ],
                DecisionStatus::SATISFIED,
                ['risk' => VetoReview::CLEARED]
            )
        );

        self::assertSame(
            RejectionDisposition::HOLD,
            $result->disposition
        );
    }

    public function test_veto_rejects_immediately(): void
    {
        $result = (new RejectionEngine)->evaluate(
            [
                RejectionPolicyConfig::veto([
                    'risk',
                    'compliance',
                ]),
            ],
            $this->context(
                [],
                DecisionStatus::PENDING,
                ['risk' => VetoReview::VETOED]
            )
        );

        self::assertSame(
            RejectionDisposition::REJECT,
            $result->disposition
        );
    }

    public function test_full_veto_clearance_removes_hold(): void
    {
        $result = (new RejectionEngine)->evaluate(
            [RejectionPolicyConfig::veto(['risk'])],
            $this->context(
                [],
                DecisionStatus::PENDING,
                ['risk' => VetoReview::CLEARED]
            )
        );

        self::assertSame(
            RejectionDisposition::NO_BLOCK,
            $result->disposition
        );
    }

    public function test_rejection_takes_precedence_over_hold(): void
    {
        $result = (new RejectionEngine)->evaluate(
            [
                RejectionPolicyConfig::anyReject(),
                RejectionPolicyConfig::veto(['risk']),
            ],
            $this->context(
                ['A' => Vote::REJECT],
                DecisionStatus::PENDING
            )
        );

        self::assertSame(
            RejectionDisposition::REJECT,
            $result->disposition
        );
    }

    public function test_registered_custom_policy(): void
    {
        $engine = new RejectionEngine([
            new FraudFlagPolicy,
        ]);

        $result = $engine->evaluate(
            [
                RejectionPolicyConfig::custom(
                    'BLOCK_CONFIRMED_FRAUD'
                ),
            ],
            $this->context(
                [],
                DecisionStatus::PENDING,
                [],
                ['fraudConfirmed' => true]
            )
        );

        self::assertSame(
            RejectionDisposition::REJECT,
            $result->disposition
        );
    }

    public function test_unknown_custom_policy_is_rejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        (new RejectionEngine)->evaluate(
            [RejectionPolicyConfig::custom('UNKNOWN')],
            $this->context([], DecisionStatus::PENDING)
        );
    }

    public function test_unknown_veto_reviewer_is_rejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        (new RejectionEngine)->evaluate(
            [RejectionPolicyConfig::veto(['risk'])],
            $this->context(
                [],
                DecisionStatus::PENDING,
                ['intruder' => VetoReview::VETOED]
            )
        );
    }
}
