<?php

namespace Tetranyble\Approval\Domain\Request;

use DateTimeImmutable;
use InvalidArgumentException;
use Tetranyble\Approval\Domain\Rejection\VetoReview;

readonly class ApprovalVetoReview
{
    public function __construct(
        public string $id,
        public string $stageKey,
        public string $reviewerId,
        public VetoReview $decision,
        public DateTimeImmutable $reviewedAt,
        public ?string $reasonCode = null,
    ) {
        foreach ([$id, $stageKey, $reviewerId] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Veto review identifiers cannot be blank');
            }
        }
        if ($reasonCode !== null && ! preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $reasonCode)) {
            throw new InvalidArgumentException('Invalid veto review reason code');
        }
        if ($decision === VetoReview::VETOED && $reasonCode === null) {
            throw new InvalidArgumentException('A veto must include a reason code');
        }
    }

    public function sameCommandAs(self $other): bool
    {
        return $this->id === $other->id
            && $this->stageKey === $other->stageKey
            && $this->reviewerId === $other->reviewerId
            && $this->decision === $other->decision
            && $this->reasonCode === $other->reasonCode;
    }
}
