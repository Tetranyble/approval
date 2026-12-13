<?php

namespace Tetranyble\Approval\Application\DTO;

use DateTimeImmutable;
use DomainException;
use Tetranyble\Approval\Domain\Authorization\ExceptionReviewDecision;

/** Frozen automated-review task, scoped to one request and one active stage. */
readonly class ExceptionReviewTask
{
    public function __construct(
        public string $workspaceId,
        public string $requestId,
        public string $stageKey,
        public string $handlerKey,
        public string $ruleKey,
        public int $ruleVersion,
        public string $automationReason,
        public string $factsHash,
        public DateTimeImmutable $requestedAt,
        public string $status = 'PENDING',
        public ?string $reviewId = null,
        public ?string $reviewerId = null,
        public ?ExceptionReviewDecision $decision = null,
        public ?string $reasonCode = null,
        public ?DateTimeImmutable $reviewedAt = null,
    ) {
        foreach ([$workspaceId, $requestId, $stageKey, $handlerKey, $ruleKey, $automationReason] as $s) {
            if (trim($s) === '') {
                throw new DomainException('Invalid exception task identity');
            }
        }
        if ($ruleVersion < 1 || ! preg_match('/^[0-9a-f]{64}$/D', $factsHash)) {
            throw new DomainException('Invalid exception task rule binding');
        }
        if (! in_array($status, ['PENDING', 'ALLOW', 'DENY', 'CANCELLED'], true)) {
            throw new DomainException('Invalid exception task state');
        }
        $resolved = in_array($status, ['ALLOW', 'DENY'], true);
        if ($resolved !== ($decision !== null) ||
            ($resolved && ($decision?->value !== $status || $reviewId === null ||
                $reviewerId === null || $reasonCode === null || $reviewedAt === null)) ||
            (! $resolved && ($reviewId !== null || $reviewerId !== null || $reasonCode !== null || $reviewedAt !== null)) ||
            ($reviewedAt !== null && $reviewedAt < $requestedAt)) {
            throw new DomainException('Incomplete or contradictory exception task outcome');
        }
    }

    public function assertsSameRequirement(self $other): void
    {
        foreach (['workspaceId', 'requestId', 'stageKey', 'handlerKey', 'ruleKey', 'ruleVersion', 'automationReason', 'factsHash'] as $key) {
            if ($this->{$key} !== $other->{$key}) {
                throw new DomainException('Automated review facts or published rule changed; resubmit for review');
            }
        }
    }
}
