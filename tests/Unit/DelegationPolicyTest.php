<?php

namespace Tetranyble\Approval\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;
use Tetranyble\Approval\Domain\Assignment\Person;
use Tetranyble\Approval\Domain\Delegation\AuthorityEvidence;
use Tetranyble\Approval\Domain\Delegation\DelegationAssessment;
use Tetranyble\Approval\Domain\Delegation\DelegationContext;
use Tetranyble\Approval\Domain\Delegation\DelegationEvaluator;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;

class DelegationPolicyTest extends TestCase
{
    private DateTimeImmutable $now;

    private DirectorySnapshot $directory;

    private DelegationEvaluator $evaluator;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable(
            '2026-12-12T12:00:00+00:00'
        );

        $this->directory = new DirectorySnapshot(
            'bank',
            [
                new Person('alice', 'bank', true),
                new Person('bob', 'bank', true),
                new Person('carol', 'bank', true),
                new Person('suspended', 'bank', false),
            ]
        );

        $this->evaluator = new DelegationEvaluator;
    }

    private function context(
        array $actionable = ['alice', 'bob'],
        array $recorded = []
    ): DelegationContext {
        return new DelegationContext(
            'bank',
            'branch:ikeja',
            'LOAN',
            'committee',
            'step-123',
            $this->now,
            ['alice', 'bob'],
            $actionable,
            $recorded
        );
    }

    private function evidence(
        DelegationMode $source = DelegationMode::EXPLICIT,
        ?DateTimeImmutable $revokedAt = null,
        ?DateTimeImmutable $validUntil = null,
        ?string $scopeKey = null,
        string $id = 'grant-1',
    ): AuthorityEvidence {
        return new AuthorityEvidence(
            id: $id,
            source: $source,
            workspaceId: 'bank',
            scopeKey: $scopeKey ?? 'branch:ikeja',
            workflowKey: 'LOAN',
            stageKey: 'committee',
            principalId: 'alice',
            delegateId: 'carol',
            authorizedBy: 'admin',
            validFrom: $this->now->modify('-1 day'),
            validUntil: $validUntil
            ?? $this->now->modify('+1 day'),
            revokedAt: $revokedAt,
        );
    }

    private function assess(
        DelegationMode $mode,
        array $evidence = [],
        string $actor = 'carol',
        ?DelegationContext $context = null,
        string $principal = 'alice',
    ): DelegationAssessment {
        return $this->evaluator->assess(
            $mode,
            $context ?? $this->context(),
            $this->directory,
            $evidence,
            $principal,
            $actor
        );
    }

    public function test_disabled_allows_only_direct_action(): void
    {
        self::assertFalse(
            $this->assess(DelegationMode::DISABLED)->permitted
        );

        self::assertTrue(
            $this->assess(
                DelegationMode::DISABLED,
                [],
                'alice'
            )->permitted
        );
    }

    public function test_explicit_grant_preserves_audit_identity(): void
    {
        $result = $this->assess(
            DelegationMode::EXPLICIT,
            [$this->evidence()]
        );

        self::assertTrue($result->permitted);
        self::assertSame('alice', $result->principalId);
        self::assertSame('carol', $result->actorId);
        self::assertSame('grant-1', $result->authorityEvidenceId);
    }

    public function test_substitute_requires_matching_policy(): void
    {
        $appointment = $this->evidence(
            DelegationMode::AUTHORIZED_SUBSTITUTE
        );

        self::assertTrue(
            $this->assess(
                DelegationMode::AUTHORIZED_SUBSTITUTE,
                [$appointment]
            )->permitted
        );

        self::assertFalse(
            $this->assess(
                DelegationMode::EXPLICIT,
                [$appointment]
            )->permitted
        );
    }

    public function test_wrong_scope_is_denied(): void
    {
        $result = $this->assess(
            DelegationMode::EXPLICIT,
            [
                $this->evidence(
                    scopeKey: 'branch:lekki'
                ),
            ]
        );

        self::assertSame(
            'NO_VALID_AUTHORITY',
            $result->reasonCode
        );
    }

    public function test_revocation_is_immediate(): void
    {
        self::assertFalse(
            $this->assess(
                DelegationMode::EXPLICIT,
                [$this->evidence(revokedAt: $this->now)]
            )->permitted
        );
    }

    public function test_expired_grant_is_denied(): void
    {
        self::assertFalse(
            $this->assess(
                DelegationMode::EXPLICIT,
                [$this->evidence(validUntil: $this->now)]
            )->permitted
        );
    }

    public function test_assigned_actor_cannot_use_another_slot(): void
    {
        $result = $this->assess(
            DelegationMode::EXPLICIT,
            [$this->evidence()],
            actor: 'bob'
        );

        self::assertSame(
            'ACTOR_HAS_OWN_SLOT',
            $result->reasonCode
        );
    }

    public function test_actor_cannot_vote_twice(): void
    {
        $context = $this->context(
            ['alice'],
            ['bob' => 'carol']
        );

        $result = $this->assess(
            DelegationMode::EXPLICIT,
            [$this->evidence()],
            context: $context
        );

        self::assertSame(
            'ACTOR_ALREADY_VOTED',
            $result->reasonCode
        );
    }

    public function test_nonactionable_slot_is_denied(): void
    {
        $result = $this->assess(
            DelegationMode::EXPLICIT,
            [$this->evidence()],
            context: $this->context([])
        );

        self::assertSame(
            'SLOT_NOT_ACTIONABLE',
            $result->reasonCode
        );
    }

    public function test_inactive_delegate_is_denied(): void
    {
        $result = $this->assess(
            DelegationMode::EXPLICIT,
            [$this->evidence()],
            actor: 'suspended'
        );

        self::assertSame(
            'INACTIVE_OR_UNKNOWN_PERSON',
            $result->reasonCode
        );
    }

    public function test_ambiguous_grants_fail_closed(): void
    {
        $result = $this->assess(
            DelegationMode::EXPLICIT,
            [
                $this->evidence(),
                $this->evidence(id: 'grant-2'),
            ]
        );

        self::assertSame(
            'AMBIGUOUS_AUTHORITY',
            $result->reasonCode
        );
    }

    public function test_duplicate_evidence_id_is_invalid(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->assess(
            DelegationMode::EXPLICIT,
            [
                $this->evidence(),
                $this->evidence(),
            ]
        );
    }
}
