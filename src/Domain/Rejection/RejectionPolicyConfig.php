<?php

namespace Tetranyble\Approval\Domain\Rejection;

class RejectionPolicyConfig
{
    /** @param list<string> $vetoReviewerIds */
    private function __construct(
        public RejectionPolicyType $type,
        public array $vetoReviewerIds = [],
        public ?string $customKey = null,
    ) {}

    public static function anyReject(): self
    {
        return new self(
            RejectionPolicyType::ANY_REJECT
        );
    }

    public static function quorumImpossible(): self
    {
        return new self(
            RejectionPolicyType::QUORUM_IMPOSSIBLE
        );
    }

    /** @param list<string> $reviewerIds */
    public static function veto(array $reviewerIds): self
    {
        if (
            $reviewerIds === [] ||
            ! array_is_list($reviewerIds)
        ) {
            throw new \InvalidArgumentException(
                'Veto authority list required'
            );
        }

        $seen = [];

        foreach ($reviewerIds as $id) {
            if (
                ! is_string($id) ||
                trim($id) === '' ||
                isset($seen[$id])
            ) {
                throw new \InvalidArgumentException(
                    'Invalid or duplicate veto reviewer'
                );
            }

            $seen[$id] = true;
        }

        return new self(
            RejectionPolicyType::VETO,
            vetoReviewerIds: $reviewerIds
        );
    }

    public static function custom(string $key): self
    {
        if (trim($key) === '') {
            throw new \InvalidArgumentException(
                'Custom policy key required'
            );
        }

        return new self(
            RejectionPolicyType::CUSTOM,
            customKey: $key
        );
    }
}
