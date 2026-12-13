<?php

namespace Tetranyble\Approval\Domain\Request;

use DateTimeImmutable;
use InvalidArgumentException;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;
use Tetranyble\Approval\Domain\Routing\StageState;

class ApprovalRequestSnapshot
{
    /**
     * @param  array<string, StageState>  $stageStates
     * @param  array<string, DateTimeImmutable>  $activatedAt
     * @param  array<string, DateTimeImmutable>  $expiryAt
     * @param  list<ApprovalDecision>  $decisions
     * @param  list<ApprovalVetoReview>  $vetoReviews
     */
    public function __construct(
        public ApprovalRequestIdentity $identity,
        public string $workflowContentHash,
        public RoutingFacts $routingFacts,
        public ApprovalRequestStatus $status,
        public array $stageStates,
        public array $activatedAt,
        public array $expiryAt,
        public array $decisions,
        public int $domainRevision,
        public DateTimeImmutable $lastChangedAt,
        public array $vetoReviews = [],
        public array $exceptionReviews = [],
    ) {
        if (! preg_match(
            '/^[0-9a-f]{64}$/D',
            $workflowContentHash
        )) {
            throw new InvalidArgumentException(
                'Invalid published workflow content hash'
            );
        }

        if ($domainRevision < 1 || $stageStates === []) {
            throw new InvalidArgumentException(
                'Empty or unversioned request snapshot'
            );
        }

        foreach ($stageStates as $key => $state) {
            if (
                ! is_string($key) ||
                $key === '' ||
                ! $state instanceof StageState
            ) {
                throw new InvalidArgumentException(
                    'Invalid stage state in snapshot'
                );
            }
        }

        foreach ([$activatedAt, $expiryAt] as $timestamps) {
            foreach ($timestamps as $key => $value) {
                if (
                    ! array_key_exists($key, $stageStates) ||
                    ! $value instanceof DateTimeImmutable
                ) {
                    throw new InvalidArgumentException(
                        'Invalid stage timestamp in snapshot'
                    );
                }
            }
        }

        foreach ($decisions as $decision) {
            if (! $decision instanceof ApprovalDecision) {
                throw new InvalidArgumentException(
                    'Invalid decision in snapshot'
                );
            }
        }

        if (! array_is_list($exceptionReviews)) {
            throw new InvalidArgumentException('Exception reviews must be a list');
        }
        foreach ($exceptionReviews as $review) {
            if (! $review instanceof ApprovalExceptionReview) {
                throw new InvalidArgumentException('Invalid exception review');
            }
        }

        if (! array_is_list($vetoReviews)) {
            throw new InvalidArgumentException('Veto reviews must be an ordered list');
        }

        foreach ($vetoReviews as $review) {
            if (! $review instanceof ApprovalVetoReview) {
                throw new InvalidArgumentException('Invalid veto review');
            }
        }
    }
}
