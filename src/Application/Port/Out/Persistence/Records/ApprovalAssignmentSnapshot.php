<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence\Records;

use DateTimeImmutable;
use InvalidArgumentException;
use Tetranyble\Approval\Domain\Assignment\AssignmentStrategy;

class ApprovalAssignmentSnapshot
{
    /** @param non-empty-list<ApprovalSlot> $slots */
    public function __construct(
        public string $requestId,
        public string $stageKey,
        public string $workspaceId,
        public string $workflowVersionId,
        public string $scopeKey,
        public AssignmentStrategy $strategy,
        public DateTimeImmutable $resolvedAt,
        public bool $businessOrdered,
        public string $provenanceHash,
        public array $slots,
    ) {
        foreach ([
            $requestId,
            $stageKey,
            $workspaceId,
            $workflowVersionId,
            $scopeKey,
        ] as $id) {
            if (trim($id) === '') {
                throw new InvalidArgumentException(
                    'Assignment identity missing'
                );
            }
        }

        if (! preg_match(
            '/^[0-9a-f]{64}$/D',
            $provenanceHash
        )) {
            throw new InvalidArgumentException(
                'Invalid assignment provenance hash'
            );
        }

        if ($slots === [] || ! array_is_list($slots)) {
            throw new InvalidArgumentException(
                'Assignment requires frozen eligible slots'
            );
        }

        $seen = [];

        foreach ($slots as $ordinal => $slot) {
            if (
                ! $slot instanceof ApprovalSlot ||
                $slot->ordinal !== $ordinal ||
                isset($seen[$slot->principalId])
            ) {
                throw new InvalidArgumentException(
                    'Duplicate or unordered assignment slot'
                );
            }

            $seen[$slot->principalId] = true;
        }
    }
}
